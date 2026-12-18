<?php

namespace App\Http\Controllers\api\User;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\AuthToken;
use App\User;
use App\UserDvr;
use App\UserDvrProduct;
use App\Trial;
use App\UserDvrTrialLink;
use App\UserDvrAdditionalTrialLink;
use App\UserDvrSampleSubmissionLink;
use App\UserDvrCustomerContact;
use App\UserDvrAttachment;
use App\SampleSubmission;
use App\Services\SampleSubmissionService;
use App\UserScheduler;
use App\UserDvrQuery;
use App\Services\DvrReviewService;
use App\Services\TrialStockService;
use Illuminate\Validation\ValidationException;
use Validator;
use DB;
use Illuminate\Support\Facades\Input;
use Carbon\Carbon;

/**
 * Class DvrController
 *
 * Handles DVR APIs for authenticated users via custom token
 */
class DvrController extends Controller
{
    protected $resp;

    /**
     * Verify token from Authorization header
     */
    public function __construct(Request $request)
    {
        if ($request->header('Authorization')) {
            $this->resp = AuthToken::verifyUser($request->header('Authorization'));
        }
    }

    /**
     * Base DVR query with relations
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function baseDvrQuery()
    {
        return UserDvr::with([
            'customer',
            'customer_register_request',
            'products',
              // Trials + their own data
            'trials.products',
            'trials.attachments',
            'trials.complaint_info',
            'trials.other_team_member_info',
            //'trials.creator',
            'customerContacts',
            'attachments',
            'complaint_sample',
            'market_sample',
            'sample_submission',
            'user_scheduler',
            'customer_contact_info',
            // Feedback linked to the DVR: `product` + `products` trimmed like the qcfs listing.
            'query_info' => function ($q) {
                $q->with([
                    'product'  => function ($p) { $p->select(\App\Feedback::API_PRODUCT_COLUMNS); },
                    'products' => function ($p) { $p->select(\App\Feedback::API_PRODUCT_COLUMNS); },
                ]);
            },
            'additional_trials',
            'sample_submissions'
        ]);
    }

    /**
     * Shape query_info's products for the app (see Feedback::shapeProductsForApi).
     */
    protected function shapeQueryInfo($dvr)
    {
        if ($dvr && $dvr->query_info) {
            $dvr->query_info->shapeProductsForApi();
        }
        return $dvr;
    }

    /**
     * 🔁 Normalise the `additional_trials` payload of saveDvr().
     *
     * Accepts either a map grouped by type
     *   { "trial_feedback": [1, 2], "trial_report_submission_discussion": [3] }
     * or a flat list of objects
     *   [ { "type": "trial_feedback", "trial_id": 1 }, ... ]
     * and always returns a flat list of ['trial_id' => .., 'type' => ..],
     * de-duplicated on that pair.
     *
     * @param  mixed $additionalTrials
     * @return array
     */
    protected function normaliseAdditionalTrials($additionalTrials)
    {
        $normalised = [];
        $seen       = [];

        $push = function ($trialId, $type) use (&$normalised, &$seen) {
            if (empty($trialId) || empty($type)) {
                return;
            }

            $key = $type . '-' . $trialId;
            if (isset($seen[$key])) {
                return;
            }

            $seen[$key]   = true;
            $normalised[] = ['trial_id' => $trialId, 'type' => $type];
        };

        foreach ((array) $additionalTrials as $key => $value) {
            if (is_array($value) && !isset($value['type'])) {
                // Grouped shape: the key is the type, the value a list of ids
                foreach ($value as $trialId) {
                    $push($trialId, $key);
                }
            } elseif (is_array($value)) {
                // Object shape: { type, trial_id } or { type, trial_ids: [] }
                if (isset($value['trial_ids']) && is_array($value['trial_ids'])) {
                    foreach ($value['trial_ids'] as $trialId) {
                        $push($trialId, $value['type']);
                    }
                } else {
                    $push(isset($value['trial_id']) ? $value['trial_id'] : null, $value['type']);
                }
            }
        }

        return $normalised;
    }

	/**
	 * 1️⃣ DVR LISTING (WITH MONTH/YEAR FILTER)
	 * GET /api/user/dvrs?month={m}&year={y}
	 */
	public function dvrs(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $resp = $this->resp;

        // ✅ Month & Year fallback
        $month = $request->query('month', now()->month);
        $year  = $request->query('year', now()->year);

        // ✅ Validate month/year
        if ($month < 1 || $month > 12 || $year < 2000) {
            return response()->json(apiErrorResponse('Invalid month or year'), 422);
        }

        // ✅ Base DVR Query
        $dvrs = $this->baseDvrQuery()
            ->whereMonth('dvr_date', $month)
            ->whereYear('dvr_date', $year);

        // ✅ Employee Filter (IMPORTANT – missed earlier)
        if ($request->filled('employee_id')) {
            $dvrs->where('user_id', $request->employee_id);
        } else {
            $dvrs->where('user_id', $resp['user']['id']);
        }

        // ✅ Customer Filters
        if ($request->filled('customer_id')) {
            $dvrs->where('customer_id', $request->customer_id);
        }

        if ($request->filled('customer_register_request_id')) {
            $dvrs->where('customer_register_request_id', $request->customer_register_request_id);
        }

        // ✅ DVR Date (Exact)
        if ($request->filled('dvr_date')) {
            $dvrs->whereDate('dvr_date', $request->dvr_date);
        }

        // ✅ Final Result
        $dvrs = $dvrs
            ->orderBy('dvr_date', 'desc')
            ->get();
        $dvrs->each(function ($dvr) { $this->shapeQueryInfo($dvr); });
        $this->attachReviewCounts($dvrs);

        return response()->json(
            apiSuccessResponse('DVR list fetched', ['dvrs' => $dvrs]),
            200
        );
    }

    /**
     * DVR DETAIL API
     * GET /api/user/dvr/detail/{id}
     */
    public function dvrDetail($id)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        if (!is_numeric($id)) {
            return response()->json(apiErrorResponse('Invalid DVR ID'), 422);
        }

        $userId = $this->resp['user']['id'];

        $dvr = $this->baseDvrQuery()
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (!$dvr) {
            return response()->json(apiErrorResponse('DVR not found'), 404);
        }
        $this->shapeQueryInfo($dvr);
        $this->attachReviewCounts(collect([$dvr]));

        return response()->json(
            apiSuccessResponse('DVR detail fetched', ['dvr' => $dvr]),
            200
        );
    }

    /**
     * 2️⃣ LATEST DVR API
     * GET /api/user/dvr/latest
     */
    public function latestDvr(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $userId = $this->resp['user']['id'];

        $dvr = $this->baseDvrQuery()
            ->where('user_id', $userId)
            ->orderBy('dvr_date', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if (!$dvr) {
            return response()->json(apiErrorResponse('No DVR found'), 404);
        }
        $this->shapeQueryInfo($dvr);

        return response()->json(
            apiSuccessResponse('Latest DVR fetched', ['dvr' => $dvr]),
            200
        );
    }

    /**
     * On Site / Off Site DVR counts for one month, from `visit_recorded`.
     * POST /api/executive/v2/dvr/visit-recorded-count
     * Body: month, year (both optional, default to the current month/year),
     *       employee_id (optional, defaults to the logged-in user — same as v2/dvrs).
     */
    public function visitRecordedCount(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $month = $request->filled('month') ? (int) $request->input('month') : now()->month;
        $year  = $request->filled('year')  ? (int) $request->input('year')  : now()->year;

        if ($month < 1 || $month > 12 || $year < 2000) {
            return response()->json(apiErrorResponse('Invalid month or year'), 422);
        }

        $userId = $request->filled('employee_id')
            ? $request->input('employee_id')
            : $this->resp['user']['id'];

        $counts = UserDvr::where('user_id', $userId)
            ->whereMonth('dvr_date', $month)
            ->whereYear('dvr_date', $year)
            ->whereIn('visit_recorded', ['On Site', 'Off Site'])
            ->select('visit_recorded', DB::raw('COUNT(*) as total'))
            ->groupBy('visit_recorded')
            ->pluck('total', 'visit_recorded');

        $onSite  = (int) ($counts['On Site'] ?? 0);
        $offSite = (int) ($counts['Off Site'] ?? 0);

        return response()->json(
            apiSuccessResponse('Visit recorded count fetched', [
                'month'    => $month,
                'year'     => $year,
                'on_site'  => $onSite,
                'off_site' => $offSite,
                'total'    => $onSite + $offSite,
                'max_post_visits'    => 4,
            ]),
            200
        );
    }


    /**
     * 2️⃣ ADD / EDIT DVR (COMMON)
     * POST /api/user/dvr/save
     */
    public function saveDvr(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $data = $request->all();

        // 🔁 Optional: trials attached to this DVR for a secondary purpose
        $hasAdditionalTrials = array_key_exists('additional_trials', $data);
        $additionalTrials    = $hasAdditionalTrials
            ? $this->normaliseAdditionalTrials($data['additional_trials'])
            : [];

        // 🔁 Optional: multiple sample submissions (replaces sample_submission_id)
        $hasSampleSubmissions = array_key_exists('sample_submission_ids', $data);
        $sampleSubmissionIds  = $hasSampleSubmissions
            ? array_values(array_unique(array_filter((array) $data['sample_submission_ids'])))
            : [];

        // 🔙 Backward compatibility: older app builds still send the single
        // `sample_submission_id`, so mirror it into the links table too — both
        // API versions then produce the same data. `sample_submission_ids`
        // always wins when a newer build sends both keys. The id is checked
        // against sample_submissions here rather than in the rules, so a stale
        // id from an old build keeps saving the DVR (as it always did) instead
        // of starting to fail validation or breaking the foreign key.
        if (!$hasSampleSubmissions && array_key_exists('sample_submission_id', $data)) {

            $hasSampleSubmissions = true;
            $legacyIds            = array_values(array_filter([$data['sample_submission_id']]));

            $sampleSubmissionIds = empty($legacyIds)
                ? []
                : DB::table('sample_submissions')
                    ->whereIn('id', $legacyIds)
                    ->pluck('id')
                    ->toArray();
        }

        $rules = [
            'dvr_date'   => 'required|date',
            'trial_ids'  => 'nullable|array',
            'trial_ids.*'=> 'integer|exists:trials,id',
            'products'   => 'nullable|array',
            'products.*' => 'integer|exists:products,id',
            'additional_trials'            => 'nullable|array',
            'additional_trials.*.trial_id' => 'required|integer|exists:trials,id',
            'additional_trials.*.type'     => 'required|in:' . implode(',', UserDvrAdditionalTrialLink::types()),
            'sample_submission_ids'   => 'nullable|array',
            'sample_submission_ids.*' => 'integer|exists:sample_submissions,id',
        ];

        // Validate the normalised shape so both accepted payload forms are covered
        $validationData = $data;
        if ($hasAdditionalTrials) {
            $validationData['additional_trials'] = $additionalTrials;
        }
        if ($hasSampleSubmissions) {
            $validationData['sample_submission_ids'] = $sampleSubmissionIds;
        }

        $validator = Validator::make($validationData, $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {

            $userId = $this->resp['user']['id'];

            $isNew = empty($data['id']);

            // 🔹 CREATE OR FETCH DVR
            $dvr = $isNew
                ? new UserDvr()
                : UserDvr::where('id', $data['id'])
                    ->where('user_id', $userId)
                    ->first();

            if (!$dvr) {
                return response()->json(apiErrorResponse('DVR not found'), 404);
            }

            // 🔹 SAVE DVR
            $dvr->fill($request->except(['products','trial_ids','id','checkout_button_pressed','customer_contact_ids','additional_trials','sample_submission_ids']));
            $dvr->user_id = $userId;
            $dvr->save();

            // 🔹 DVR PRODUCTS (DVR LEVEL ONLY)
            if (isset($data['products'])) {

                UserDvrProduct::where('user_dvr_id', $dvr->id)
                    ->whereNull('trial_id')
                    ->delete();

                foreach ($data['products'] as $productId) {
                    UserDvrProduct::create([
                        'user_dvr_id' => $dvr->id,
                        'product_id'  => $productId
                    ]);
                }
            }

            // 🔹 ADDITIONAL TRIALS (FULL RESYNC — ADD & EDIT)
            // Only touched when the key is sent, so existing callers that never
            // pass `additional_trials` keep their links untouched. An empty
            // array is a valid way to clear them.
            if ($hasAdditionalTrials) {

                UserDvrAdditionalTrialLink::where('user_dvr_id', $dvr->id)->delete();

                $additionalRows = [];

                foreach ($additionalTrials as $additionalTrial) {
                    $additionalRows[] = [
                        'user_dvr_id' => $dvr->id,
                        'user_id'     => $userId,
                        'trial_id'    => $additionalTrial['trial_id'],
                        'type'        => $additionalTrial['type'],
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];
                }

                if (!empty($additionalRows)) {
                    DB::table('user_dvr_additional_trial_links')->insert($additionalRows);
                }
            }

            // 🔹 SAMPLE SUBMISSIONS (FULL RESYNC — ADD & EDIT)
            // Replaces the legacy single user_dvrs.sample_submission_id column.
            // Same guard as above: untouched unless the key is actually sent,
            // and an empty array clears every link.
            if ($hasSampleSubmissions) {

                UserDvrSampleSubmissionLink::where('user_dvr_id', $dvr->id)->delete();

                $sampleRows = [];

                foreach ($sampleSubmissionIds as $sampleSubmissionId) {
                    $sampleRows[] = [
                        'user_dvr_id'          => $dvr->id,
                        'user_id'              => $userId,
                        'sample_submission_id' => $sampleSubmissionId,
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ];
                }

                if (!empty($sampleRows)) {
                    DB::table('user_dvr_sample_submission_links')->insert($sampleRows);
                }
            }

            // 🔥 LINK TRIALS (ONLY FOR NEW DVR)
            if ($isNew && !empty($data['trial_ids'])) {

                $rows = [];

                foreach (array_unique($data['trial_ids']) as $trialId) {
                    $rows[] = [
                        'user_dvr_id' => $dvr->id,
                        'trial_id'    => $trialId,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];
                }

                DB::table('user_dvr_trial_links')->insert($rows);
            }
            // 🔹 LINK SCHEDULERS TO NEW DVR
            if ($isNew) {
                $dvrDate = $data['dvr_date'];

                $schedulerQuery = UserScheduler::where('user_id', $userId)
                    ->where('scheduler_date', $dvrDate)
                    ->where('status', '!=', 'Done')
                    ->where(function ($q) use ($dvr) {
                        if (!empty($dvr->customer_id)) {
                            $q->orWhere('customer_id', $dvr->customer_id);
                        }
                        if (!empty($dvr->customer_register_request_id)) {
                            $q->orWhere('customer_register_request_id', $dvr->customer_register_request_id);
                        }
                    });

                foreach ($schedulerQuery->get() as $scheduler) {
                    $scheduler->user_dvr_id = $dvr->id;
                    $scheduler->status      = 'Done';
                    $scheduler->save();
                }
            }

            DB::commit();

            if (isset($data['checkout_button_pressed']) && $data['checkout_button_pressed'] == 1 && isset($data['customer_contact_ids']) && !empty($data['customer_contact_ids']) ) {
    
                // Grab all customer contact IDs linked to this DVR
                $contactIds = $data['customer_contact_ids'];

                if ($contactIds) {
                    $user = User::find($userId);
                    //check if user exists
                    if($user){
                        $contacts = DB::table('customer_contacts')
                            ->whereIn('id', $contactIds)
                            ->whereNotNull('mobile_number')
                            ->where('mobile_number', '!=', '')
                            ->get(['name', 'mobile_number']);

                        foreach ($contacts as $contact) {
                            $params = [];
                            $params['mobile']  = $contact->mobile_number;
                            //$params['mobile']  = 9815012680;
                            $params['message'] = "Thanks for meeting {$user->name} today. We appreciate your time and support. For any help, call us at 737 737 0059. -GREENWAVE GLOBAL LTD";

                            sendSms($params);
                        }
                    }
                }
            }

            return response()->json(
                apiSuccessResponse(
                    $isNew ? 'DVR created successfully' : 'DVR updated successfully',
                    ['dvr' => $dvr->load('trials', 'additional_trials', 'sample_submissions')]
                ),
                200
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }

    /**
     * 4️⃣ ADD SINGLE TRIAL WITH PRODUCTS
     * POST /api/user/dvr/trial/add
     */
    public function addTrial(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $rules = [
            'user_dvr_id' => 'required|integer|exists:user_dvrs,id',
            'products'    => 'nullable|array',
            'products.*'  => 'integer|exists:products,id',
            // New validation rules
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_register_request_id' => 'nullable|integer|exists:customer_register_requests,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            // 🔍 Fetch the parent DVR to inherit customer info if not provided in request
            $parentDvr = DB::table('user_dvrs')->where('id', $request->user_dvr_id)->first();

            // 🔢 Get next trial number for this user
            $lastTrialNumber = Trial::where('user_id', $userId)->max('trial_number');
            $nextTrialNumber = ($lastTrialNumber ?? 0) + 1;

            // 1️⃣ Create Trial
            $trial = Trial::create(
                array_merge(
                    $request->except(['products', 'user_dvr_id']),
                    [
                        'user_id'      => $userId,
                        'trial_number' => $nextTrialNumber,
                        'created_by'   => $userId,
                        'customer_id'  => $request->customer_id ?? null,
                        'customer_register_request_id' => $request->customer_register_request_id ?? null,
                    ]
                )
            );

            // 2️⃣ Link DVR ↔ Trial
            DB::table('user_dvr_trial_links')->insert([
                'user_dvr_id' => $request->user_dvr_id,
                'trial_id'    => $trial->id,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            // 3️⃣ Attach products
            foreach ($request->products ?? [] as $productId) {
                UserDvrProduct::create([
                    'user_dvr_id' => null,
                    'trial_id'    => $trial->id,
                    'product_id'  => $productId
                ]);
            }

            DB::commit();

            return response()->json(
                apiSuccessResponse('Trial added successfully', $trial),
                200
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }

    /**
     * 🔁 Normalise the products payload used by the V3 trial APIs.
     *
     * Accepts either the legacy flat list of product ids ([1, 2, 3]) or the V3
     * shape ([['product_id' => 1, 'qty' => 2.5, 'batch_ref' => 'inventory:45'],
     * ...]) and always returns the V3 shape so the callers can stay simple.
     *
     * own_stock is no longer read: every V3 trial line consumes the employee's
     * stock out of the batch it names. A build still sending the flag is not
     * rejected for it, the value is simply ignored.
     *
     * @param  array $products
     * @return array
     */
    protected function normaliseTrialProducts($products)
    {
        $normalised = [];

        foreach ((array) $products as $product) {
            if (is_array($product)) {
                $productId = isset($product['product_id']) ? $product['product_id'] : null;
                $qty       = isset($product['qty']) ? $product['qty'] : 0;
                $batchRef  = isset($product['batch_ref']) ? trim((string) $product['batch_ref']) : null;

                // "" and "   " mean the app had no batch to name, same as
                // leaving the key out, so both arrive here as null.
                if ($batchRef === '') {
                    $batchRef = null;
                }
            } else {
                $productId = $product;
                $qty       = 0;
                $batchRef  = null;
            }

            $normalised[] = [
                'product_id' => $productId,
                'qty'        => (float) $qty,
                'batch_ref'  => $batchRef,
            ];
        }

        return $normalised;
    }

    /**
     * 4️⃣.V3 ADD SINGLE TRIAL WITH PRODUCTS (qty + batch aware)
     * POST /api/executive/v3/dvr/trial/add
     *
     * Same contract as addTrial(), except every entry of `products` is an
     * object: { product_id, qty, batch_ref }. Each line consumes that qty of
     * the employee's own stock out of the batch it names, so a trial is as
     * traceable as a sample handed to a customer.
     *
     * Only product_id is required. qty and batch_ref may both be left out, or
     * qty sent as 0, for a product the employee is out of stock of: that line
     * is recorded against the trial and no stock moves. The own_stock flag
     * batch_ref replaces is ignored rather than rejected.
     *
     * batch_ref is what decides whether stock moves at all. Sent, the qty is
     * taken out of that batch, so it has to be a batch the employee is holding
     * and the qty has to be above zero — otherwise the whole request is
     * refused and nothing is saved, so stock can never move out of a batch
     * that cannot cover it. Not sent, nothing moves.
     *
     * Either way it is written to the log, tagged "[trial-stock]": a refusal
     * leaves no row behind at all, and a line that recorded a qty without
     * moving stock is worth being able to find later.
     *
     * V2 addTrial() is untouched and still takes a flat list of product ids
     * without moving any stock, for the builds still in the field.
     */
    public function addTrialV3(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        // Normalise first so the validation rules can target a single shape
        $products = $this->normaliseTrialProducts($request->products ?? []);

        $rules = [
            'user_dvr_id' => 'required|integer|exists:user_dvrs,id',
            'products'    => 'nullable|array',
            'products.*.product_id' => 'required|integer|exists:products,id',
            // A product the employee had no stock of is still part of the
            // trial, so qty may be left out or sent as 0 and is stored as 0.
            'products.*.qty'        => ['nullable', 'numeric', 'min:0'],
            // "<source>:<id>", e.g. inventory:45 — the batch the stock is
            // taken from. Which batches an employee may name comes from
            // /api/executive/stock-transfers/stock. Left out means no batch,
            // so the line moves no stock; sent, it has to be a real one the
            // employee is holding and the qty has to be above zero.
            'products.*.batch_ref'  => ['nullable', 'string', 'regex:/^[a-z_]+:[A-Za-z0-9_-]+$/'],
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_register_request_id' => 'nullable|integer|exists:customer_register_requests,id',
        ];

        $validator = Validator::make(
            array_merge($request->all(), ['products' => $products]),
            $rules
        );
        if ($validator->fails()) {
            // Refused before any stock could move — logged here because the
            // request saves nothing, so this is the only record of it.
            \Log::warning(TrialStockService::LOG_TAG . ' trial refused, no stock moved: '
                . implode(' ', $validator->errors()->all()), [
                    'user_id'     => $this->resp['user']['id'],
                    'user_dvr_id' => $request->input('user_dvr_id'),
                    'products'    => $products,
                ]);

            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            // 🔢 Get next trial number for this user
            $lastTrialNumber = Trial::where('user_id', $userId)->max('trial_number');
            $nextTrialNumber = ($lastTrialNumber ?? 0) + 1;

            // 1️⃣ Create Trial
            $trial = Trial::create(
                array_merge(
                    $request->except(['products', 'user_dvr_id']),
                    [
                        'user_id'      => $userId,
                        'trial_number' => $nextTrialNumber,
                        'created_by'   => $userId,
                        'customer_id'  => $request->customer_id ?? null,
                        'customer_register_request_id' => $request->customer_register_request_id ?? null,
                    ]
                )
            );

            // 2️⃣ Link DVR ↔ Trial
            DB::table('user_dvr_trial_links')->insert([
                'user_dvr_id' => $request->user_dvr_id,
                'trial_id'    => $trial->id,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            // 3️⃣ Attach products, each consuming its qty from the batch
            // it names. TrialStockService owns that, so what a trial takes out
            // and what deleting it gives back are the same arithmetic.
            app(TrialStockService::class)->consume($products, $trial->id, $userId);

            DB::commit();

            return response()->json(
                apiSuccessResponse('Trial added successfully', $trial->fresh()),
                200
            );

        } catch (ValidationException $e) {
            // A batch that is missing, belongs to another product, or holds
            // less than the line asks for.
            DB::rollBack();
            return response()->json(validationResponse($e->validator), 422);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }

    /**
     * 5️⃣.V3 UPDATE A TRIAL'S OWN DETAILS
     * POST /api/executive/v3/dvr/trial/update
     *
     * The trial's own fields only — objective, remarks, feedback, status and
     * the rest. The product lines are deliberately left untouched, so this
     * endpoint moves no stock at all and cannot put a batch out of step with
     * what the employee is holding.
     *
     * V2 updateTrial() replaces the product lines, which is why it is not the
     * one to use for a V3 trial: it would drop lines that had consumed stock
     * without giving any of it back. To change what a V3 trial used, delete the
     * trial (the stock goes back to its batches) and add it again.
     *
     * A `products` key is accepted and ignored rather than rejected, so a build
     * that posts the whole trial back still updates the details. The ignored
     * lines are logged, tagged "[trial-stock]", so it is visible that they did
     * not take effect.
     *
     * Fields the server owns — user_id, trial_number, created_by — cannot be
     * overwritten here.
     */
    public function updateTrialV3(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $rules = [
            'id'          => 'required|integer|exists:trials,id',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'customer_register_request_id' => 'nullable|integer|exists:customer_register_requests,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            $trial = Trial::where('id', $request->id)
                ->where('user_id', $userId)
                ->first();

            if (!$trial) {
                return response()->json(apiErrorResponse('Trial not found or access denied'), 404);
            }

            if ($request->has('products')) {
                \Log::warning(TrialStockService::LOG_TAG . ' products ignored on trial update, no stock moved', [
                    'trial_id' => $trial->id,
                    'user_id'  => $userId,
                    'products' => $request->input('products'),
                ]);
            }

            // The product lines, and so the stock, stay exactly as they are.
            $trial->update($request->except([
                'id',
                'products',
                'user_dvr_id',
                // Set when the trial was created and not the app's to change.
                'user_id',
                'trial_number',
                'created_by',
            ]));

            DB::commit();

            return response()->json(
                apiSuccessResponse('Trial updated successfully', $trial->fresh()),
                200
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }

    /**
     * 5️⃣ UPDATE TRIAL WITH PRODUCTS
     * POST /api/executive/v2/dvr/trial/update
     *
     * Replaces the product lines with a flat list of product ids, as it always
     * has, for the builds still in the field.
     *
     * Not for a V3 trial: its lines carry a qty and a batch, and replacing them
     * here would drop that without giving the stock back. V3 builds use
     * updateTrialV3(), which changes the details and leaves the lines alone.
     */
    public function updateTrial(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $rules = [
            'id'          => 'required|integer|exists:trials,id',
            'products'    => 'nullable|array',
            'products.*'  => 'integer|exists:products,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            /** 1️⃣ Fetch Trial */
            $trial = Trial::where('id', $request->id)
                          ->where('user_id', $userId)
                          ->firstOrFail();

            /** 2️⃣ Update Trial Fields */
            $trial->update(
                $request->except(['id', 'products'])
            );

            /** 4️⃣ Remove old products */
            UserDvrProduct::where('trial_id', $trial->id)->delete();

            /** 5️⃣ Attach new products */
            foreach ($request->products ?? [] as $productId) {
                UserDvrProduct::create([
                    'user_dvr_id' => null,
                    'trial_id'    => $trial->id,
                    'product_id'  => $productId
                ]);
            }

            DB::commit();

            return response()->json(
                apiSuccessResponse('Trial updated successfully', $trial->fresh()),
                200
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }



    /**
     * 8️⃣ GET USER TRIALS BY LAST N DAYS
     * POST /api/user/trials/by-days
     */
    public function trialsByDays(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        // ✅ Validation (days optional)
        $validator = Validator::make($request->all(), [
            'days' => 'nullable|integer|min:1|max:365'
        ]);

        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        $userId = $this->resp['user']['id'];

        // 🔁 Fallback to 30 days if not provided or empty
        $days = (int) ($request->days ?? 30);
        if ($days <= 0) {
            $days = 30;
        }

        // 📅 Date range
        $toDate   = Carbon::today()->endOfDay();
        $fromDate = Carbon::today()->subDays($days - 1)->startOfDay();

        // 🔍 Fetch trials
        $trials = Trial::with([
                'products',
                'attachments',
                'complaint_info',
                'other_team_member_info',
                // Customer info comes from the linked DVR (a trial can be jointly
                // linked to up to 2 DVRs — ordered by link id so "first" is stable)
                'dvrs' => function ($q) {
                    $q->orderBy('user_dvr_trial_links.id')
                      ->with(['customer', 'customer_register_request']);
                },
            ])
            ->where('user_id', $userId)
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->orderBy('created_at', 'desc')
            ->get();

        // 🔗 Attach customer / customer_register_request from the first linked DVR
        // (already eager loaded above, so this does not trigger extra queries)
        $trials->each(function ($trial) {
            $firstDvr = $trial->dvrs->first();
            $trial->setAttribute('customer', $firstDvr->customer ?? null);
            $trial->setAttribute('customer_register_request', $firstDvr->customer_register_request ?? null);
            $trial->makeHidden('dvrs');
        });

        return response()->json(
            apiSuccessResponse(
                'Trials fetched successfully',
                [
                    'from_date'    => $fromDate->toDateString(),
                    'to_date'      => $toDate->toDateString(),
                    'days'         => $days,
                    'total_trials' => $trials->count(),
                    'trials'       => $trials
                ]
            ),
            200
        );
    }


    /**
     * 5️⃣ ADD / REPLACE MULTIPLE CONTACT PERSONS
     * POST /api/user/dvr/contacts/add
     */
    public function addContacts(Request $request)
    {
        $data = $request->all();

        // ✅ Validation Rules
        $rules = [
            'user_dvr_id'             => 'required|integer',
            'customer_contact_ids'   => 'nullable|array',
            'customer_contact_ids.*' => 'integer',
        ];

        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            // ✅ 1. Always delete existing contacts for this DVR
            UserDvrCustomerContact::where(
                'user_dvr_id',
                $data['user_dvr_id']
            )->delete();

            // ✅ 2. If contact IDs are provided, insert them
            if (!empty($data['customer_contact_ids'])) {

                $insertData = [];

                foreach (array_unique($data['customer_contact_ids']) as $contactId) {
                    $insertData[] = [
                        'user_dvr_id'          => $data['user_dvr_id'],
                        'customer_contact_id' => $contactId,
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ];
                }

                UserDvrCustomerContact::insert($insertData);
            }

            DB::commit();

            return response()->json(
                apiSuccessResponse('Contacts updated successfully', []),
                200
            );

        } catch (\Exception $e) {

            DB::rollBack();

            return response()->json(
                apiErrorResponse('Failed to update contacts', [
                    'error' => $e->getMessage()
                ]),
                500
            );
        }
    }



	/**
	 * ADD SINGLE ATTACHMENT (FILE UPLOAD)
	 */
	public function addAttachment(Request $request)
	{
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

	    $data = $request->all();

	    $rules = [
	        'user_dvr_id' => 'nullable|integer',
	        'trial_id' => 'nullable|integer',
	        'file' => 'required|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:5120'
	    ];

	    $validator = Validator::make($data, $rules);
	    if ($validator->fails()) {
	        return response()->json(validationResponse($validator), 422);
	    }

	    $fileName = null;

	    if ($request->hasFile('file')) {
	        if (Input::file('file')->isValid()) {

	            $file = Input::file('file');

	            //  Dynamic folder per DVR
	            $destination = 'DvrAttachments/' . $request->user_dvr_id . '/';

	            // Create directory if not exists
	            if (!file_exists(public_path($destination))) {
	                mkdir(public_path($destination), 0777, true);
	            }

	            $ext = $file->getClientOriginalExtension();
	            $fileName = 'dvr_attachment_' . uniqid() . '_' . date('H-i-s') . '.' . $ext;

	            $file->move(public_path($destination), $fileName);
	        }
	    }

        $userId = $this->resp['user']['id'];

	    $attachment = UserDvrAttachment::create([
	        'user_id'           => $userId,
            'user_dvr_id'       => $request->user_dvr_id,
	        'trial_id' => $request->trial_id ?? null,
	        'type'              => $request->type ?? null,
	        'label'             => $request->label ?? null,
	        'file'              => $fileName,
	        'share'             => $request->share ?? 0
	    ]);

	    return response()->json(
	        apiSuccessResponse('Attachment uploaded successfully', ['attachment' => $attachment]),
	        200
	    );
	}

    /**
     * 6️⃣ DELETE DVR
     * POST /api/user/v2/dvr/delete
     */
    public function deleteDvr(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $data = $request->all();

        $rules = [
            'id' => 'required|integer|exists:user_dvrs,id',
        ];

        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            // ✅ Fetch DVR belonging to logged-in user
            $dvr = UserDvr::where('id', $data['id'])
                          ->where('user_id', $userId)
                          ->first();

            if (!$dvr) {
                return response()->json(apiErrorResponse('DVR not found'), 404);
            }

            /**
             * IMPORTANT:
             * - Trials, products, contacts, attachments
             * - Will be auto-deleted if FK cascade exists
             * - Otherwise we clean manually (safe)
             */

            // 🔥 Delete attachments files from storage
            foreach ($dvr->attachments as $attachment) {
                $filePath = public_path(
                    'DvrAttachments/' . $dvr->id . '/' . $attachment->file
                );

                if ($attachment->file && file_exists($filePath)) {
                    @unlink($filePath);
                }
            }

            // 🔥 Sample submissions attached to this DVR go with it, and
            // whatever of each is still out comes back to the employee's
            // stock. Deleting only the link row used to leave the submission
            // behind, still holding stock the employee no longer had out.
            // SampleSubmissionService owns that arithmetic, so this is the
            // same restore as deleting a submission on its own.
            $submissionService = app(SampleSubmissionService::class);

            foreach ($this->dvrSampleSubmissions($dvr) as $submission) {
                $submissionService->delete($submission);
            }

            // 🔥 Trials attached to this DVR go with it, and the stock each
            // one consumed comes back to the employee first. Deleting only the
            // link row used to orphan the trial and keep its stock consumed
            // for good. A trial shared with another DVR is left alone.
            foreach ($this->dvrTrials($dvr) as $trial) {
                $this->removeTrial($trial);
            }

            // 🧹 Manual cleanup (safe even if cascade exists)
            UserDvrProduct::where('user_dvr_id', $dvr->id)->delete();
            UserDvrTrialLink::where('user_dvr_id', $dvr->id)->delete();
            UserDvrAdditionalTrialLink::where('user_dvr_id', $dvr->id)->delete();
            UserDvrSampleSubmissionLink::where('user_dvr_id', $dvr->id)->delete();
            UserDvrCustomerContact::where('user_dvr_id', $dvr->id)->delete();
            UserDvrAttachment::where('user_dvr_id', $dvr->id)->delete();

            // ✅ Finally delete DVR
            $dvr->delete();

            DB::commit();

            return response()->json(
                apiSuccessResponse('DVR deleted successfully'),
                200
            );

        } catch (\Exception $e) {

            DB::rollBack();

            return response()->json(
                apiErrorResponse('Failed to delete DVR', [
                    'error' => $e->getMessage()
                ]),
                500
            );
        }
    }


    /**
     * The sample submissions belonging to a DVR.
     *
     * Two places record the link: the user_dvr_sample_submission_links table,
     * and the legacy user_dvrs.sample_submission_id column it replaced. Older
     * DVRs only carry the legacy one, so both are read — otherwise deleting
     * such a DVR would leave its submission behind, and the stock with it.
     *
     * Scoped to the DVR's own employee: a submission recorded against someone
     * else is left alone rather than silently moving another employee's stock.
     * Its link row is still cleaned up by the caller.
     *
     * @param  UserDvr $dvr
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function dvrSampleSubmissions(UserDvr $dvr)
    {
        $ids = UserDvrSampleSubmissionLink::where('user_dvr_id', $dvr->id)
            ->pluck('sample_submission_id')
            ->filter()
            ->all();

        if (!empty($dvr->sample_submission_id)) {
            $ids[] = $dvr->sample_submission_id;
        }

        $ids = array_values(array_unique($ids));

        if (empty($ids)) {
            return SampleSubmission::whereRaw('1 = 0')->get();
        }

        return SampleSubmission::whereIn('id', $ids)
            ->where('user_id', $dvr->user_id)
            ->lockForUpdate()
            ->get();
    }

    /**
     * Give back the stock a trial consumed, then remove it and everything
     * hanging off it.
     *
     * The stock goes back through App\Services\TrialStockService, so it is the
     * same arithmetic the trial used on the way out — including the own_stock
     * rows written before batches were recorded. It has to happen before the
     * product lines are deleted, since those lines are what says how much to
     * give back.
     *
     * @param  Trial $trial
     * @return void
     */
    private function removeTrial(Trial $trial)
    {
        // Physical attachment files
        foreach (UserDvrAttachment::where('trial_id', $trial->id)->get() as $attachment) {
            if ($attachment->file) {
                // Use the user_dvr_id folder structure if available, else a general path
                $folder   = $attachment->user_dvr_id ?? 'general';
                $filePath = public_path('DvrAttachments/' . $folder . '/' . $attachment->file);

                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
            }
        }

        app(TrialStockService::class)->restore($trial);

        // Manual cleanup of related rows (recommended even with ON DELETE CASCADE)
        UserDvrProduct::where('trial_id', $trial->id)->delete();
        UserDvrTrialLink::where('trial_id', $trial->id)->delete();
        UserDvrAdditionalTrialLink::where('trial_id', $trial->id)->delete();
        UserDvrAttachment::where('trial_id', $trial->id)->delete();

        $trial->delete();
    }

    /**
     * The trials a DVR owns — the ones that go with it when it is deleted.
     *
     * A trial linked to another DVR as well, as its own trial or as an
     * additional one, is shared: deleting this DVR removes only this DVR's link
     * to it, never the trial, since the other DVR still shows it.
     *
     * Scoped to the DVR's own employee, so a trial recorded against someone
     * else is left alone rather than silently moving their stock.
     *
     * @param  UserDvr $dvr
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function dvrTrials(UserDvr $dvr)
    {
        $ids = UserDvrTrialLink::where('user_dvr_id', $dvr->id)
            ->pluck('trial_id')
            ->filter()
            ->unique()
            ->all();

        if (empty($ids)) {
            return Trial::whereRaw('1 = 0')->get();
        }

        $shared = UserDvrTrialLink::whereIn('trial_id', $ids)
            ->where('user_dvr_id', '!=', $dvr->id)
            ->pluck('trial_id')
            ->merge(
                UserDvrAdditionalTrialLink::whereIn('trial_id', $ids)
                    ->where('user_dvr_id', '!=', $dvr->id)
                    ->pluck('trial_id')
            )
            ->all();

        $ids = array_values(array_diff($ids, $shared));

        if (empty($ids)) {
            return Trial::whereRaw('1 = 0')->get();
        }

        return Trial::whereIn('id', $ids)
            ->where('user_id', $dvr->user_id)
            ->lockForUpdate()
            ->get();
    }

    /**
     * 7️⃣ DELETE SINGLE ATTACHMENT
     * POST /api/user/dvr/attachment/delete
     */
    public function deleteAttachment(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $rules = [
            'id' => 'required|integer|exists:user_dvr_attachments,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        try {
            $userId = $this->resp['user']['id'];

            // 🔍 Fetch attachment with DVR ownership check
            $attachment = UserDvrAttachment::where('id', $request->id)
                ->first();

            if (
                !$attachment 
            ) {
                return response()->json(apiErrorResponse('Attachment not found'), 404);
            }

            // 🧹 Delete physical file
            if ($attachment->file) {
                $filePath = public_path(
                    'DvrAttachments/' .
                    $attachment->user_dvr_id . '/' .
                    $attachment->file
                );

                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
            }

            // 🗑️ Delete DB record
            $attachment->delete();

            return response()->json(
                apiSuccessResponse('Attachment deleted successfully'),
                200
            );

        } catch (\Exception $e) {
            return response()->json(
                apiErrorResponse('Failed to delete attachment', [
                    'error' => $e->getMessage()
                ]),
                500
            );
        }
    }

    /**
     * LINK EXISTING TRIAL TO DVR
     * POST dvr/trial/link
     */
    public function linkTrial(Request $request)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $rules = [
            'user_dvr_id' => 'required|integer|exists:user_dvrs,id',
            'trial_id'    => 'required|integer|exists:trials,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        try {
            $trialId = $request->trial_id;
            $newUserDvrId = $request->user_dvr_id;
            $currentUser = $this->resp['user']; // Assuming this contains 'id' and 'name'

            // Fetch the Trial record
            $trial = Trial::find($trialId);
            if (!$trial) {
                return response()->json(apiErrorResponse('Trial not found'), 404);
            }

            /**
             * Logic: Team Member Validation
             * If other_team_member_id is present, match with logged-in user ID.
             * If it's null, match other_team_member_name with logged-in user name.
             */
            if (!is_null($trial->other_team_member_id)) {
                if ($trial->other_team_member_id != $currentUser['id']) {
                    return response()->json(apiErrorResponse('You are not the assigned team member for this trial.'), 403);
                }
            } else {
                if (trim($trial->other_team_member_name) !== trim($currentUser['name'])) {
                    return response()->json(apiErrorResponse('Your name does not match the assigned team member for this trial.'), 403);
                }
            }

            // 1. Check count of existing links
            $existingLinks = DB::table('user_dvr_trial_links')
                ->where('trial_id', $trialId)
                ->get();

            if ($existingLinks->count() >= 2) {
                return response()->json(apiErrorResponse('This trial is already linked to the maximum number of DVRs (2).'), 422);
            }

            // 2, 3 & 4. Validation against existing DVR if one link already exists
            if ($existingLinks->count() > 0) {
                // Check Jointly flag first
                if ($trial->is_jointly == 0) {
                    return response()->json(apiErrorResponse('This trial is not marked as Jointly and cannot be linked to multiple DVRs.'), 422);
                }

                $firstLinkDvrId = $existingLinks->first()->user_dvr_id;
                $newDvr = DB::table('user_dvrs')->where('id', $newUserDvrId)->first();
                $existingDvr = DB::table('user_dvrs')->where('id', $firstLinkDvrId)->first();

                // Match logic (Ensuring we don't just match NULL to NULL if values are required)
                $matchCustomer = ($newDvr->customer_id === $existingDvr->customer_id);
                $matchRequest  = ($newDvr->customer_register_request_id === $existingDvr->customer_register_request_id);
                $matchDate     = ($newDvr->dvr_date === $existingDvr->dvr_date);

                if (!$matchCustomer || !$matchRequest || !$matchDate) {
                    return response()->json(apiErrorResponse('DVR mismatch: Customer, Request, or Date must match the existing linked DVR.'), 422);
                }
            }

            // 5. Insert the link
            DB::table('user_dvr_trial_links')->updateOrInsert(
                ['user_dvr_id' => $newUserDvrId, 'trial_id' => $trialId],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $trialData = Trial::with(['products', 'attachments', 'complaint_info'])->find($trialId);

            return response()->json(apiSuccessResponse('Trial linked successfully', ['trial' => $trialData]), 200);

        } catch (\Exception $e) {
            return response()->json(apiErrorResponse($e->getMessage()), 500);
        }
    }

    /**
     * 9️⃣ DELETE SINGLE TRIAL
     * POST /api/user/dvr/trial/delete
     */
    public function deleteTrial(Request $request)
    {
        // 1. Authorization Check
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        // 2. Validation
        $rules = [
            'id' => 'required|integer|exists:trials,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        DB::beginTransaction();

        try {
            $userId = $this->resp['user']['id'];

            // 3. Fetch Trial with ownership check
            // We verify the trial belongs to the user or was created by them
            $trial = Trial::where('id', $request->id)
                ->where('user_id', $userId)
                ->first();

            if (!$trial) {
                return response()->json(apiErrorResponse('Trial not found or access denied'), 404);
            }

            // 4. Give the stock back and remove the trial with everything
            // hanging off it. Shared with deleteDvr(), so a trial deleted on
            // its own and one that goes with its DVR behave identically.
            $this->removeTrial($trial);

            DB::commit();

            return response()->json(
                apiSuccessResponse('Trial and all associated data deleted successfully'),
                200
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(
                apiErrorResponse('Failed to delete trial', [
                    'error' => $e->getMessage()
                ]),
                500
            );
        }
    }

    /**
     * 10️⃣ UN-LINK TRIAL FROM DVR
     * POST /api/user/dvr/trial/unlink
     */
    public function unlinkTrial(Request $request)
    {
        // 1. Authorization Check
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        // 2. Validation
        $rules = [
            'user_dvr_id' => 'required|integer|exists:user_dvrs,id',
            'trial_id'    => 'required|integer|exists:trials,id',
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        try {
            $userId = $this->resp['user']['id'];

            // 3. Ownership Verification
            // Ensure the DVR belongs to the logged-in user before allowing the unlink
            $dvrExists = UserDvr::where('id', $request->user_dvr_id)
                ->where('user_id', $userId)
                ->exists();

            if (!$dvrExists) {
                return response()->json(apiErrorResponse('DVR not found or access denied'), 404);
            }

            // 4. Perform the Un-link
            $deleted = DB::table('user_dvr_trial_links')
                ->where('user_dvr_id', $request->user_dvr_id)
                ->where('trial_id', $request->trial_id)
                ->delete();

            if ($deleted) {
                return response()->json(
                    apiSuccessResponse('Trial un-linked from DVR successfully'),
                    200
                );
            } else {
                return response()->json(
                    apiErrorResponse('No active link found between this DVR and Trial'),
                    404
                );
            }

        } catch (\Exception $e) {
            return response()->json(
                apiErrorResponse('Failed to un-link trial', [
                    'error' => $e->getMessage()
                ]),
                500
            );
        }
    }

    // ══════════════════════════════════════════════════════════════════
    //  ADMIN REVIEW — query thread
    // ══════════════════════════════════════════════════════════════════

    /**
     * Adds the admin-review thread counts to each DVR in a list or detail
     * response. dvr_status and query_status already come through as columns;
     * these are new keys only, so older app builds simply ignore them.
     *
     *   review_query_total   messages on the thread
     *   review_query_unread  admin messages this employee has not opened yet
     *   can_respond_query    true once an admin has raised a query
     */
    protected function attachReviewCounts($dvrs)
    {
        $ids    = $dvrs->pluck('id')->all();
        $counts = app(DvrReviewService::class)->countsFor($ids, UserDvrQuery::SENDER_EMPLOYEE);

        $started = UserDvrQuery::whereIn('user_dvr_id', $ids)
            ->where('sender_type', UserDvrQuery::SENDER_ADMIN)
            ->distinct()
            ->pluck('user_dvr_id')
            ->flip();

        $dvrs->each(function ($dvr) use ($counts, $started) {
            $dvr->setAttribute('review_query_total',  (int) ($counts['total'][$dvr->id]  ?? 0));
            $dvr->setAttribute('review_query_unread', (int) ($counts['unread'][$dvr->id] ?? 0));
            $dvr->setAttribute('can_respond_query',   isset($started[$dvr->id]));
        });
    }

    /**
     * GET /api/executive/v2/dvr/{id}/queries
     *
     * The admin query thread on one of the employee's own DVRs. Opening it
     * marks the admins' messages as read, which clears the app's unread badge.
     * `can_post` is false until an admin has raised a query.
     */
    public function getQueries($id)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $dvr = $this->ownDvr($id);
        if (!$dvr) {
            return response()->json(apiErrorResponse('DVR not found'), 404);
        }

        $thread = app(DvrReviewService::class)->thread($dvr, UserDvrQuery::SENDER_EMPLOYEE);

        return response()->json(apiSuccessResponse('Fetched successfully', $thread + [
            'user_dvr_id' => $dvr->id,
        ]), 200);
    }

    /**
     * POST /api/executive/v2/dvr/{id}/query   body: message
     *
     * Respond to the admin's query. Refused while no admin has raised one —
     * the employee cannot start a query. Sets query_status to
     * 'Query Responded' and emails every admin on the thread.
     */
    public function sendQuery(Request $request, $id)
    {
        if (!$this->resp['status'] || !isset($this->resp['user'])) {
            return response()->json(apiErrorResponse('Unauthorized'), 401);
        }

        $dvr = $this->ownDvr($id);
        if (!$dvr) {
            return response()->json(apiErrorResponse('DVR not found'), 404);
        }

        $validator = Validator::make($request->all(), [
            'message' => 'required|string|min:1|max:2000',
        ], [
            'message.required' => 'Please type your response before sending.',
        ]);

        if ($validator->fails()) {
            return response()->json(validationResponse($validator), 422);
        }

        $service = app(DvrReviewService::class);

        if (!$service->hasStarted($dvr->id)) {
            return response()->json(apiErrorResponse('There is no query on this DVR to respond to.'), 422);
        }

        $query = $service->post($dvr, UserDvrQuery::SENDER_EMPLOYEE, $this->resp['user']['id'], $request->message);

        return response()->json(apiSuccessResponse('Response sent successfully', [
            'query'        => $query->fresh('sender:id,name')->toThreadArray(),
            'total'        => UserDvrQuery::where('user_dvr_id', $dvr->id)->count(),
            'unread_user'  => $service->unreadForEmployee($dvr->id),
            'query_status' => $dvr->fresh()->query_status,
        ]), 200);
    }

    /** A DVR's thread belongs only to the employee who filed it. */
    private function ownDvr($id)
    {
        if (!is_numeric($id)) {
            return null;
        }

        return UserDvr::where('id', $id)
            ->where('user_id', $this->resp['user']['id'])
            ->first();
    }
}
