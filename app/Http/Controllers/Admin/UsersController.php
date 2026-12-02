<?php

namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Input;
use App\Http\Requests;
use Illuminate\Support\Facades\Route;
use App\User;
use App\Designation;
use App\Region;
use App\CustomerRegisterRequest;
use App\UserDepartmentRegion;
use App\UserDepartment;
use App\UserDepartmentProduct;
use App\UserCustomer;
use App\ProductDetail;
use App\Customer;
use App\Dealer;
use DB;
use Cookie;
use Session;
use Crypt;
use Illuminate\Support\Facades\Mail;
use Validator;
use Image;
use App\UserIncentive;
use App\UserRole;
use App\Module;
class UsersController extends Controller
{
    //
    public function users(Request $Request){
        Session::put('active','users'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = User::with(['shares','departments'=>function($query){
                $query->with('department');
            }])->where('type','!=','admin');
            if(!empty($data['name'])){
                $querys = $querys->where('name','like','%'.$data['name'].'%');
            }
            if(!empty($data['company_name'])){
                $querys = $querys->where('company_name','like','%'.$data['company_name'].'%');
            }
            if(!empty($data['email'])){
                $querys = $querys->where('email','like','%'.$data['email'].'%');
            }
            if (!empty($data['department'])) {
                $querys->whereHas('departments.department', function ($q) use ($data) {
                    $q->where('department', 'like', '%' . $data['department'] . '%');
                });
            }
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                	->skip($iDisplayStart)->take($iDisplayLength)
                	->OrderBy('name','ASC')
                	->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            $rolesExtraPermission = \App\UserRole::checkExtraPermission(4,'roles');
            $resetPinExtraPermission = \App\UserRole::checkExtraPermission(4,'reset_pin');
            $linkProductsExtraPermission = \App\UserRole::checkExtraPermission(4,'link_products');
            foreach($querys as $user){ 
                $departmentNames = [];
                if (!empty($user['departments'])) {
                    foreach ($user['departments'] as $dep) {
                        if (!empty($dep['department']['department'])) {
                            $departmentNames[] = $dep['department']['department'];
                        }
                    }
                }

                $departmentsCommaSeparated = implode(', ', $departmentNames);

                $checked='';
                if($user['status']==1){
                    $checked='on';
                }else{
                    $checked='off';
                }
                $actionValues='
                    <a title="Edit User" class="btn btn-sm green margin-top-10" href="'.url('admin/add-edit-user/'.$user['id']).'"> <i class="fa fa-edit"></i>
                    </a>';
                if($rolesExtraPermission && $user['web_access'] =="Yes"){
                    $actionValues .='
                    <a title="Update Role" class="btn btn-sm yellow margin-top-10" href="'.url('admin/update-role/'.$user['id']).'"> <i class="fa fa-clock-o"></i>
                    </a>';
                }
                if ($linkProductsExtraPermission && $user['app_access'] == "Yes") {
                    $actionValues .= '
                    <a  title="Link Products" 
                       class="btn btn-sm purple margin-top-10" 
                       href="'.route('admin.users.products', $user['id']).'">
                       <i class="fa fa-link"></i>
                    </a> 
                    <a title="Attendance Settings" class="btn btn-sm green-jungle margin-top-10"
                            href="' . route('admin.users.attendance.settings', $user['id']) . '">
                            <i class="fa fa-calendar"></i>
                    </a>
                    <a href="'. route('admin.users.app-manual-pdf', $user['id']) . '" 
                       class="btn btn-info btn-sm margin-top-10" 
                       title="Download App Manual"
                       target="_blank">
                        <i class="fa fa-book"></i>
                    </a>';
                }

                if ($resetPinExtraPermission && $user['app_access'] == "Yes" && !empty($user['hash_salt'])) {
                    $actionValues .= '
                    <a title="Reset Pin" class="btn btn-sm red margin-top-10" 
                       href="'.url('admin/user-reset-pin/'.$user['id']).'" 
                       onclick="return confirm(\'Are you sure you want to reset the pin?\');">
                       Reset Pin
                    </a>';
                }

                $num = ++$i;
                $records["data"][] = array(     
                    $num,
                    $user['name'],
                    $user['email'],
                    $departmentsCommaSeparated,
                    '<div style="text-align:center;">'.count($user['shares']).'</div>',
                     // Web Access column
                    '<div style="text-align:center; font-size: 20px;">' . 
                        ($user['web_access'] == 'Yes' 
                            ? '<span style="color:green;">&#10004;</span>' 
                            : '<span style="color:red;">&#10006;</span>') . 
                    '</div>',

                    // App Access column
                    '<div style="text-align:center; font-size: 20px;">' . 
                        ($user['app_access'] == 'Yes' 
                            ? '<span style="color:green;">&#10004;</span>' 
                            : '<span style="color:red;">&#10006;</span>') . 
                    '</div>',
                    '<div  id='.$user['id'].' rel=users class="bootstrap-switch  bootstrap-switch-'.$checked.'  bootstrap-switch-wrapper bootstrap-switch-animate toogle_switch">
                    <div class="bootstrap-switch-container" ><span class="bootstrap-switch-handle-on bootstrap-switch-primary">&nbsp;Active&nbsp;&nbsp;</span><label class="bootstrap-switch-label">&nbsp;</label><span class="bootstrap-switch-handle-off bootstrap-switch-default">&nbsp;Inactive&nbsp;</span></div></div>',   
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        $title = "Employees";
        return View::make('admin.users.users')->with(compact('title'));
    }

    public function addEditUser(Request $request,$userid=NULL){
        $selCusts =array();
        $selAppRoles = array();
        if(!empty($userid)){
            $empdata = User::with(['departments','shares'])->where('id',$userid)->first();
            $empdata = json_decode(json_encode($empdata),true);
            //echo "<pre>"; print_r($empdata); die;
            $selCusts = UserCustomer::where('user_id',$empdata['id'])->pluck('customer_id')->toArray(); 
            //echo "<pre>"; print_r($selCusts); die;
            $selProductTypes = explode(',',$empdata['product_types']);
            /*if(empty($empdata['product_types'])){
                $selProductTypes = array_filter($selProductTypes);
            }*/
            if(!empty($empdata['app_roles'])){
                $selAppRoles = explode(',',$empdata['app_roles']);
            }
            $title ="Edit User";
        }else{
            $title ="Add User";
            $empdata =array();
            $selProductTypes = array();
        }
        // Linked dealers (Marketing only): top-level confirmed dealers.
        // Already-linked dealers are kept in the list so they are not lost on save
        // if their stage changed later.
        $selLinkedDealers = array();
        if(!empty($userid)){
            $selLinkedDealers = DB::table('user_linked_dealers')->where('user_id',$userid)->pluck('dealer_id')->toArray();
        }
        $linkableDealers = Dealer::select('id','business_name','city')
            ->whereNull('parent_id')
            ->where(function($q) use ($selLinkedDealers){
                $q->where(function($q2){
                    $q2->where('stage','confirmed')->where('is_delete',0);
                })->orWhereIn('id',$selLinkedDealers);
            })
            ->orderBy('business_name')
            ->get();

        // A dealer can belong to one employee only: dealer_id => other employee's name
        $dealersLinkedToOthers = DB::table('user_linked_dealers')
            ->join('users','users.id','=','user_linked_dealers.user_id')
            ->when(!empty($userid), function($q) use ($userid){
                return $q->where('user_linked_dealers.user_id','!=',$userid);
            })
            ->pluck('users.name','user_linked_dealers.dealer_id')
            ->toArray();

        return view('admin.users.add-edit-user')->with(compact('title','empdata','selCusts','selProductTypes','selAppRoles','selLinkedDealers','linkableDealers','dealersLinkedToOthers'));
    }

    public function saveUser(Request $request){
        try{
            if($request->ajax()){
                $data = $request->all();
                /*echo "<pre>"; print_r($data); die;*/
                if($data['employeeid']==""){
                    $type ="add";
                    $emailunique = "unique:users,email";
                    $mobileunique = "unique:users,mobile";
                    $pwdValidation = "bail|required|min:6";
                }else{ 
                    $type ="update";
                    $emailunique = "unique:users,email,".$data['employeeid'];
                    $mobileunique = "unique:users,mobile,".$data['employeeid'];
                    $pwdValidation = "bail|min:6";
                }
                $validator = Validator::make($request->all(), [
                        'name'    => 'bail|required',
                        'email'   => 'bail|required|email|'.$emailunique,
                        'mobile'  => 'bail|required|digits:10|numeric|'.$mobileunique,
                        'emergency_contact_person_mobile'  => 'bail|digits:10|numeric',
                        //'gender'  => 'bail|required',
                        //'correspondence_address'  => 'bail|required',
                        //'permanent_address'  => 'bail|required',
                        //'aadhar'  => 'bail|required',
                        //'salary_account_no'  => 'bail|required',
                        'dob'     => 'bail|required|date_format:Y-m-d',
                        'level'   => 'bail|required|integer|between:1,4', 
                        //'joining_date'     => 'bail|required|date_format:Y-m-d',
                        //'joining_type' =>'bail|required',
                        //'permanent_from'      => 'required_if:joining_type,==,Permanent|nullable|date_format:Y-m-d',
                        //'password' => $pwdValidation
                    ]
                );
                if($validator->passes()) {
                    $data = $request->all();
                    //echo "<pre>"; print_r($data); die;
                    if(!isset($data['user_depts'])){
                        return response()->json(['status'=>false,'errors'=>array('user_depts'=> ['Please add atleast one user department'])]);
                    }
                    // A dealer can be linked to one employee only — check before saving anything
                    if (!empty($data['linked_dealers'])) {
                        $takenDealers = DB::table('user_linked_dealers')
                            ->join('users','users.id','=','user_linked_dealers.user_id')
                            ->join('dealers','dealers.id','=','user_linked_dealers.dealer_id')
                            ->whereIn('user_linked_dealers.dealer_id', (array)$data['linked_dealers'])
                            ->when(!empty($data['employeeid']), function($q) use ($data){
                                return $q->where('user_linked_dealers.user_id','!=',$data['employeeid']);
                            })
                            ->get(['dealers.business_name','users.name']);
                        if ($takenDealers->isNotEmpty()) {
                            $msg = $takenDealers->map(function($t){
                                return $t->business_name.' is already linked to '.$t->name;
                            })->implode(', ');
                            return response()->json(['status'=>false,'errors'=>array('linked_dealers'=> [$msg])]);
                        }
                    }
                    //DB::beginTransaction();
                    if($type =="add"){
                        $user = new User; 
                    }else{
                        $user = User::find($data['employeeid']); 
                    }
                    if(isset($data['product_types']) && !empty($data['product_types'])){
                        $user->product_types = implode(',',$data['product_types']);
                    }else{
                        $user->product_types = '';
                    }
                    $user->name = $data['name'];
                    $user->email = $data['email'];
                    $user->designation = $data['designation'];
                    $user->type = "employee";
                    $user->correspondence_address = $data['correspondence_address'];
                    $user->base_city = $data['base_city'];
                    $user->permanent_address = $data['permanent_address'];
                    $user->aadhar = $data['aadhar'];
                    $user->emergency_contact_person = $data['emergency_contact_person'];
                    $user->home_landline_no = $data['home_landline_no'];
                    $user->aadhar = $data['aadhar'];
                    $user->emergency_contact_person_mobile = $data['emergency_contact_person_mobile'];
                    //$user->joining_type = $data['joining_type'];
                    $user->gender = $data['gender'];
                    $user->dob = $data['dob'];
                    $user->joining_date = $data['joining_date'];
                    $user->travel_charges_per_km = $data['travel_charges_per_km'];
                    /*if(!empty($data['permanent_from'])){
                        $user->permanent_from = $data['permanent_from'];
                    }*/
                    $user->mobile = $data['mobile'];
                    $user->status = $data['status'];
                    $user->is_authenticated = $data['is_authenticated'];
                    $user->pan = $data['pan'];
                    //$user->show_class = $data['show_class'];
                    $user->show_weightage = $data['show_weightage'];
                    $user->driving_license = $data['driving_license'];
                    $user->salary_account_no = $data['salary_account_no'];
                    $user->web_access = $data['web_access'];
                    $user->app_access = $data['app_access'];
                    $user->conveyance_selection_allowed = $data['conveyance_selection_allowed'];
                    $user->probation_period = $data['probation_period'];
                    $user->level = $data['level'];
                    //$user->should_verify_visit = $data['should_verify_visit'];
                    /*if(!empty($data['password'])){
                        $user->password = bcrypt($data['password']);
                    }*/
                    if($request->hasFile('image')){
                        $file = $request->file('image');
                        $img = Image::make($file);
                        $destination = public_path('/images/AdminImages/');
                        $ext = $file->getClientOriginalExtension();
                        $mainFilename = "profile".uniqid().time().".".$ext;
                        $img->save($destination.$mainFilename);
                        $user->image = $mainFilename;
                    }else{
                        /*if($data['gender'] =="Male"){
                            $user->image = 'male.jpg';
                        }else{
                            $user->image = 'female.png';
                        }*/
                    }

                    $proofsArr = array('aadhar_proof','driving_license_proof','pan_proof');
                    foreach ($proofsArr as $key => $proofFile) {
                        if($request->hasFile($proofFile)){
                            $file = $request->file($proofFile);
                            $destination = public_path('/images/UserProofs/');
                            $ext = strtolower($file->getClientOriginalExtension());
                            $mainFilename = $proofFile . uniqid() . time() . '.' . $ext;

                            if ($ext === 'pdf') {
                                // PDF — just move it, don't pass through Intervention Image
                                $file->move($destination, $mainFilename);
                            } else {
                                // Image — process through Intervention Image as before
                                $img = Image::make($file);
                                $img->save($destination . $mainFilename);
                            }

                            $user->$proofFile = $mainFilename;
                        }
                    }
                    $user->app_roles = "";
                    if(isset($data['app_roles']) && !empty($data['app_roles'])){
                        $user->app_roles = implode(',',$data['app_roles']);
                    }
                    $user->save();
                    // ── Handle Attachments ─────────────────────────────────────────
                    if (isset($data['attachments']) && is_array($data['attachments'])) {
                     
                        $attachmentDestination = public_path('/images/UserAttachments/');
                     
                        // Make sure the directory exists
                        if (!file_exists($attachmentDestination)) {
                            mkdir($attachmentDestination, 0755, true);
                        }
                     
                        foreach ($data['attachments'] as $attKey => $attData) {
                     
                            $label      = $attData['label']       ?? '';
                            $existingId = $attData['existing_id'] ?? null;
                            $showInApp  = isset($attData['show_in_app']) ? 1 : 0;
                     
                            if (empty($label)) { continue; }
                     
                            if ($request->hasFile("attachments.{$attKey}.file")) {
                     
                                $file         = $request->file("attachments.{$attKey}.file");
                                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                                $ext          = $file->getClientOriginalExtension(); // always pdf
                     
                                // Sanitise original name and append random string to avoid duplicates
                                $safeName    = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $originalName);
                                $storedName  = $safeName . '_' . uniqid() . '.' . $ext;
                     
                                $file->move($attachmentDestination, $storedName);
                     
                                if ($existingId) {
                                    // Update existing record — delete old file first
                                    $oldRecord = DB::table('user_attachments')->where('id', $existingId)->first();
                                    if ($oldRecord && file_exists($attachmentDestination . $oldRecord->file_path)) {
                                        @unlink($attachmentDestination . $oldRecord->file_path);
                                    }
                                    DB::table('user_attachments')->where('id', $existingId)->update([
                                        'label'         => $label,
                                        'original_name' => $file->getClientOriginalName(),
                                        'file_path'     => $storedName,
                                        'show_in_app'   => $showInApp,
                                        'updated_at'    => now(),
                                    ]);
                                } else {
                                    // Insert new record
                                    DB::table('user_attachments')->insert([
                                        'user_id'       => $user->id,
                                        'label'         => $label,
                                        'original_name' => $file->getClientOriginalName(),
                                        'file_path'     => $storedName,
                                        'show_in_app'   => $showInApp,
                                        'created_at'    => now(),
                                        'updated_at'    => now(),
                                    ]);
                                }
                     
                            } elseif ($existingId) {
                                // No new file uploaded — just update show_in_app toggle
                                DB::table('user_attachments')->where('id', $existingId)->update([
                                    'show_in_app' => $showInApp,
                                    'updated_at'  => now(),
                                ]);
                            }
                            // If no file and no existing_id — new row with no file uploaded, skip silently
                        }
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | REPLACE the user_depts foreach block in saveUser() with this.
                    |
                    | ROOT CAUSE:
                    | dept_regions in the JSON is built by subToRegionMap in JS.
                    | subToRegionMap is populated by AJAX calls to /get-sub-regions.
                    | These AJAX calls are async — when rebuildDeptJson() runs on form submit,
                    | the map may not be ready yet, so dept_regions = [].
                    |
                    | THE FIX:
                    | The form already posts regions[] and subregions[] as separate fields
                    | (from the select name="regions[]" and name="subregions[]").
                    | Use those directly in the controller to save user_department_regions.
                    | No need to rely on dept_regions in the JSON at all.
                    |--------------------------------------------------------------------------
                    */

                    // Delete existing dept data
                    DB::table('user_departments')->where('user_id', $user->id)->delete();
                    DB::table('user_customers')->where('user_id', $user->id)->delete();

                    // Get the posted regions and subregions directly from form
                    // These are posted as regions[] and subregions[] from the blade selects
                    $postedRegions    = isset($data['regions'])    ? (array)$data['regions']    : [];
                    $postedSubRegions = isset($data['subregions']) ? (array)$data['subregions'] : [];

                    foreach ($data['user_depts'] as $key => $userDept) {
                        $userDeptArr = json_decode($userDept, true);

                        $userdept                  = new UserDepartment;
                        $userdept->user_id         = $user->id;
                        $userdept->department_id   = $userDeptArr['department_id'];
                        $userdept->designation_id  = NULL;
                        $userdept->report_to = !empty($userDeptArr['report_to']) ? $userDeptArr['report_to'] : null;
                        $userdept->save();

                        // ── Save regions/subregions ────────────────────────────────────
                        // Use dept_regions from JSON if available (has parentId#subId format).
                        // Fall back to posted regions[] + subregions[] if dept_regions is empty
                        // (happens when subToRegionMap wasn't ready when form was submitted).

                        if (!empty($userDeptArr['dept_regions'])) {

                            // dept_regions is populated correctly — use it as before
                            foreach ($userDeptArr['dept_regions'] as $userRegion) {
                                $explodeRegion = explode('#', $userRegion);
                                if (count($explodeRegion) === 2) {
                                    $saveUserRegion                      = new UserDepartmentRegion;
                                    $saveUserRegion->user_id             = $user->id;
                                    $saveUserRegion->user_department_id  = $userdept->id;
                                    $saveUserRegion->region_id           = $explodeRegion[0];
                                    $saveUserRegion->sub_region_id       = $explodeRegion[1];
                                    $saveUserRegion->save();
                                }
                            }

                        } elseif (!empty($postedSubRegions)) {

                            // dept_regions was empty (JS map wasn't ready) — fall back to
                            // the directly posted subregions[] and find their parent regions
                            // from the regions table.

                            $subRegionRows = DB::table('regions')
                                ->whereIn('id', $postedSubRegions)
                                ->get();

                            foreach ($subRegionRows as $subRegionRow) {
                                // Only save if the parent region was also selected
                                // (or if no regions were explicitly posted, save all)
                                if (empty($postedRegions) || in_array($subRegionRow->parent_id, $postedRegions)) {
                                    $saveUserRegion                     = new UserDepartmentRegion;
                                    $saveUserRegion->user_id            = $user->id;
                                    $saveUserRegion->user_department_id = $userdept->id;
                                    $saveUserRegion->region_id          = $subRegionRow->parent_id;
                                    $saveUserRegion->sub_region_id      = $subRegionRow->id;
                                    $saveUserRegion->save();
                                }
                            }
                        }

                        // ── Products ───────────────────────────────────────────────────
                        if (!empty($userDeptArr['products'])) {
                            foreach ($userDeptArr['products'] as $productInfo) {
                                $saveUserPro                      = new UserDepartmentProduct;
                                $saveUserPro->user_id             = $user->id;
                                $saveUserPro->user_department_id  = $userdept->id;
                                $saveUserPro->product_id          = $productInfo;
                                $saveUserPro->save();
                            }
                        }

                        // ── Customers ──────────────────────────────────────────────────
                        if (!empty($userDeptArr['customer_ids'])) {
                            foreach ($userDeptArr['customer_ids'] as $custid) {
                                $saveUserCustomer                  = new UserCustomer;
                                $saveUserCustomer->customer_id     = $custid;
                                $saveUserCustomer->designation_id  = null;
                                $saveUserCustomer->user_id         = $user->id;
                                $saveUserCustomer->save();
                            }
                        }
                    }
                    // ── Linked dealers (Marketing only) ───────────────────────────
                    $isMarketing = false;
                    foreach ($data['user_depts'] as $userDept) {
                        $userDeptArr = json_decode($userDept, true);
                        if (!empty($userDeptArr['department_id']) && $userDeptArr['department_id'] == User::MARKETING_DEPARTMENT_ID) {
                            $isMarketing = true;
                        }
                    }
                    $linkedDealerIds = array();
                    if ($isMarketing && !empty($data['linked_dealers'])) {
                        // Keep only valid top-level dealers
                        $linkedDealerIds = Dealer::whereNull('parent_id')
                            ->whereIn('id', (array)$data['linked_dealers'])
                            ->pluck('id')->toArray();
                    }
                    $user->linked_dealers()->sync($linkedDealerIds);

                    /*if(!isset($data['customers'])){
                        $data['customers'] = array();
                    }
                    if($type =="add"){
                        $user->customers()->attach($data['customers']); 
                    }else{
                        $user->customers()->sync($data['customers']);  
                    }*/
                    //DB::commit();
                    $redirectTo = url('/admin/users?s');
                    return response()->json(['status'=>true,'message'=>'ok','url'=>$redirectTo]);
                }else{
                    return response()->json(['status'=>false,'errors'=>$validator->messages()]);
                }
            }
        }catch(\Exception $e){
            return response()->json(['status'=>false,'message'=>$e->getMessage(),'errors'=>array('password'=>$e->getMessage())]);
        }
    }

    public function deleteUserProof(Request $request)
    {
        try {
            if ($request->ajax()) {
                $userId    = $request->input('user_id');
                $proofField = $request->input('proof_field'); // e.g. pan_proof

                $allowedFields = ['pan_proof', 'aadhar_proof', 'driving_license_proof'];
                if (!in_array($proofField, $allowedFields)) {
                    return response()->json(['status' => false, 'message' => 'Invalid field.']);
                }

                $user = User::find($userId);
                if (!$user) {
                    return response()->json(['status' => false, 'message' => 'User not found.']);
                }

                $filePath = public_path('/images/UserProofs/' . $user->$proofField);
                if ($user->$proofField && file_exists($filePath)) {
                    @unlink($filePath);
                }

                $user->$proofField = null;
                $user->save();

                return response()->json(['status' => true, 'message' => 'File deleted successfully.']);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()]);
        }
    }

    // ──────────────────────────────────────────────────────────────────────────────
    // Replace your existing userProducts() method in your UserController with this:
    // ──────────────────────────────────────────────────────────────────────────────

    public function userProducts($id)
    {
        $user = User::findOrFail($id);

        // fullHierarchy() now internally fetches moq, dispatch, not_available,
        // and the latest dealer_price for each product — no changes needed here.
        $hierarchy = ProductDetail::fullHierarchy();
        //echo "<pre>"; print_r($hierarchy); die;
        // Get already linked product IDs for this user
        $selectedProducts = $user->products()->pluck('product_id')->toArray();

        $title = "Link Products - " . $user->name;

        return view('admin.users.user_products', compact(
            'user',
            'hierarchy',
            'selectedProducts',
            'title'
        ));
    }

    public function saveUserProducts(Request $request, $id)
    {
        $user = User::findOrFail($id);

        // If no checkbox selected, make empty array
        $productIds = $request->input('products', []);

        // Sync pivot table
        $user->products()->sync($productIds);

        return redirect()
            ->route('admin.users.products', $user->id)
            ->with('success', 'Products linked successfully.');
    }

    public function resetPin($userid){
        User::where('id',$userid)->update([
            'hash_salt' => null,
            'enable_passcode' =>0
        ]);
        return redirect::to('/admin/users')->with('flash_message_success','PIN has been reset successfully');
    }


    public function openUserDeptModal(Request $request){
        if($request->ajax()){
            $data = $request->all();
            return response()->json([
                'view' => (String)View::make('admin.users.user-dept-modal'),
            ]); 
        }
    }

    public function appendDesignationInfo(Request $request){
        if($request->ajax()){
            $data = $request->all();
           // $designationids = Designation::getReportDesignations($data['designation']);
            //$getDesignationDetails = DB::table('designations')->where('id',$data['designation'])->first();
            //$userids = UserDepartment::wherein('designation_id',$designationids)->pluck('user_id')->toArray();
            //$userids = array_merge(array(1),$userids);
            $departmentInfo = \App\Department::where('id',$data['department'])->first();
            $getDesignationDetails =  new \stdClass();
            $getDesignationDetails->type  = "";
            if($departmentInfo->department == "Marketing"){
                $getDesignationDetails->type  ="region";
                $getDesignationDetails->multiple_region  =1;
                $getDesignationDetails->multiple_sub_region  =1;
                $getDesignationDetails->having_customer  =0;
            }
            $reportingUsers  = DB::table('users')->select('id','name','designation')->where('status',1);
            if(!empty($data['empid'])){
                $reportingUsers = $reportingUsers->where('id','!=',$data['empid']);
            }
            $reportingUsers = $reportingUsers->get();
            $reportingUsers =  json_decode(json_encode($reportingUsers),true);
            return response()->json([
                'view' => (String)View::make('admin.users.append-designation-info')->with(compact('getDesignationDetails','reportingUsers')),
            ]);
        }
    }

    public function getSubRegions(Request $request){
        if($request->ajax()){
            $data = $request->all();
            if(is_array($data['regions'])){
                $regions[] = $data['regions'];
                $regions = array_flatten($regions);
            }else{
                $regions[0] = $data['regions'];
            }
            $getSubRegions = DB::table('regions')->wherein('parent_id',$regions)->get();
            $getSubRegions = json_decode(json_encode($getSubRegions),true);
            $appendSubRegions ="";
            foreach($getSubRegions as $subRegion){
                $appendSubRegions .= '<option value="'.$subRegion['id'].'">'.$subRegion['region'].'</option>';
            }
            return $appendSubRegions;
        }
    }

    public function addUserDeptDesignation(Request $request){
        if($request->ajax()){
            $data = $request->all();
            $data['department'] = $data['department_id'];
            $resp = UserDepartment::userdeptinfo($data);
            //$designationInfo = $resp['designationInfo'];
            $designationInfo = array();
            $departmentInfo = $resp['departmentInfo'];
            $reportToInfo = $resp['reportToInfo'];
            $subRegions = $resp['subRegions'];
            $products = $resp['products'];
            $customers = $resp['customers'];
            return response()->json([
                'view' => (String)View::make('admin.users.user-dept-list')->with(compact('departmentInfo','designationInfo','reportToInfo','subRegions','products','customers')),
            ]);
        }
    }

    public function appendCustomers(Request $request){
        if($request->ajax()){
            $data = $request->all();
            $customers = array();
            $appendCusts ="";
            if(isset($data['subRegions']) && !empty($data['subRegions'])){
                $getCities = DB::table('region_cities')->wherein('region_id',$data['subRegions'])->pluck('city')->toArray();
                $custIds = DB::table('customer_cities')->wherein('city_name',$getCities)->pluck('customer_id')->toArray();
                $customers = DB::table('customers')->select('id','name')->wherein('id',$custIds)->get();
                $customers = json_decode(json_encode($customers),true);
                foreach($customers as $customer){
                    $appendCusts .= '<option value="'.$customer['id'].'">'.$customer['name'].'</option>';
                }
                return $appendCusts;
            }else{
                return $appendCusts;
            }
        }
    }

    public function userIncentives(Request $Request){
        Session::put('active','userincentives');
        $users = UserIncentive::join('users','users.id','=','user_incentives.user_id')->groupby('users.id')->pluck('users.name','users.id')->toArray();
        //echo "<pre>"; print_r($users); die;
        /*if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = UserIncentive::join('users','users.id','=','user_incentives.user_id')->select('user_incentives.*','users.name');
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('user_incentives.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $userincentive){ 
                $actionValues='
                    <a title="Edit" class="btn btn-sm green margin-top-10" href="'.url('/admin/add-edit-user-incentive/'.$userincentive['id']).'"> <i class="fa fa-edit"></i>
                    </a>
                    <a style="display:none;" title="Clone" class="btn btn-sm yellow margin-top-10" href="'.url('/admin/add-edit-user-incentive/?type=clone&id='.$userincentive['id']).'"> <i class="fa fa-plus"></i>
                    </a>';
                $num = ++$i;
                $records["data"][] = array(      
                    $userincentive['id'],
                    $userincentive['name'],
                    date('M Y',strtotime($userincentive['start_date'])),
                    "Rs. " .$userincentive['range_from'],
                    "Rs. " .$userincentive['range_to'],
                    $userincentive['discount']."%", 
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }*/
        $title = "Employee Incentive";
        return View::make('admin.users.user-incentives')->with(compact('title','users'));
    }

    public function addEditUserIncentive(Request $request,$userincentiveid=NULL){
        $getLastDiscount = array();
        if(!empty($userincentiveid)){
            $userincentivedata = UserIncentive::join('users','users.id','=','user_incentives.user_id')->select('user_incentives.*','users.name')->where('user_incentives.id',$userincentiveid)->first();

            $title ="Edit Employee Incentive";
        }else{
            $title ="Add Employee Incentive";
            $userincentivedata =array();
        }
        $userids = DB::table('user_departments')->where('department_id',2)->pluck('user_id')->toArray();
        $users = DB::table('users')->wherein('id',$userids)->get();
        $users = json_decode(json_encode($users),true);
        return view('admin.users.add-edit-user-incentive')->with(compact('title','userincentivedata','getLastDiscount','users','userincentiveid'));
    }

    public function saveUserIncentive(Request $request){
        try{
            if($request->ajax()){
                $data = $request->all();
                if($data['userincentiveid']==""){
                    $type ="add";
                }else{ 
                    $type ="update";
                }
                $validator = Validator::make($request->all(), [
                    'user_id' => 'bail|required',
                    /*'start_date' => 'bail|required|date_format:Y-m-d',*/
                    'range_from' => 'bail|required|regex:/^\d+(\.\d{1,2})?$/',
                    'range_to' => 'bail|required|regex:/^\d+(\.\d{1,2})?$/|gt:'.$data['range_from'],
                    'discount' => 'bail|required|regex:/^\d+(\.\d{1,2})?$/|gt:0|lte:99',     
                ]);
                if($validator->passes()) {
                    $data = $request->all();
                    unset($data['_token']);
                    if($type =="add"){
                        $userincentive = new UserIncentive; 
                    }else{
                        $userincentive = UserIncentive::find($data['userincentiveid']);
                        //Update Next Slot
                        /*$getNextDis = UserIncentive::whereDate('start_date',$data['start_date'])->where('end_date',$data['end_date'])->where('designation_id',$data['designation_id'])->where('range_from',$userincentive->range_to +1)->first();
                        $getNextDis = json_decode(json_encode($getNextDis),true);
                        if($getNextDis){
                            if($getNextDis['range_to'] > ($data['range_to'] +1) ){
                                DB::table('user_incentives')->where('id',$getNextDis['id'])->update(['range_from'=>$data['range_to']+1]);
                            }else{
                                return response()->json(['status'=>false,'errors'=>array('range_to'=>array('Range To value cannot be updated becuase its exceeded for next slot'))]);
                            }
                        }*/
                    }
                    $userincentive->user_id = $data['user_id'];
                    $userincentive->month = $data['month'];
                    $userincentive->year = $data['year'];
                    $start_date = $data['year'].'-'.$data['month']."-01";
                    $userincentive->start_date = date('Y-m-d',strtotime($start_date));
                    $userincentive->range_from = $data['range_from'];
                    $userincentive->range_to   = $data['range_to'];
                    $userincentive->discount   = $data['discount'];
                    $userincentive->save();
                    $redirectTo = url('/admin/user-incentives?s');
                    return response()->json(['status'=>true,'message'=>'ok','url'=>$redirectTo]);
                }else{
                    return response()->json(['status'=>false,'errors'=>$validator->messages()]);
                }
            }
        }catch(\Exception $e){
            return response()->json(['status'=>false,'message'=>$e->getMessage(),'errors'=>array('value'=>$e->getMessage())]);
        }
    }

    public function deleteUserIncentive($incentiveid){
        UserIncentive::where('id',$incentiveid)->delete();
        return redirect::back()->with('flash_message_success','Record has been deleted successfully');
    }


    public function updateRole(Request $request, $userid)
    {
        $rolesExtraPermission = \App\UserRole::checkExtraPermission(4,'roles');
        if(!$rolesExtraPermission){
            return redirect('/admin/dashboard')->with('flash_message_error','You have no right to access this functionality');
        }

        $getModules = Module::where('shown_in_roles', '1')->where('status', 1)->get();
        $getModules = json_decode(json_encode($getModules), true);

        $getRoleDetails = UserRole::where('user_id', $userid)->get();

        if ($request->isMethod('post')) {
            $data = $request->all();

            foreach ($data['module_id'] as $moduleId => $moduleData) {
                $userRole = UserRole::where('user_id', $userid)
                    ->where('module_id', $moduleId)
                    ->first();

                if (!$userRole) {
                    $userRole = new UserRole;
                    $userRole->user_id = $userid;
                    $userRole->module_id = $moduleId;
                }

                // Set fixed access fields (view/edit/delete)
                $userRole->view_access = isset($moduleData['view_access']) ? 1 : 0;
                $userRole->edit_access = isset($moduleData['edit_access']) ? 1 : 0;
                $userRole->delete_access = isset($moduleData['delete_access']) ? 1 : 0;

                // Handle extra_permissions as JSON
                if (isset($moduleData['extra_permissions']) && is_array($moduleData['extra_permissions'])) {
                    // Filter extra_permissions so only keys with value 1 remain (checked)
                    $filteredExtras = [];
                    foreach ($moduleData['extra_permissions'] as $key => $value) {
                        // Treat checked as 1, unchecked might be missing or 0
                        $filteredExtras[$key] = ($value == 1 || $value === '1') ? 1 : 0;
                    }
                    // Save as JSON string
                    $userRole->extra_permissions = json_encode($filteredExtras);
                } else {
                    // No extra permissions selected, save null or empty JSON
                    $userRole->extra_permissions = null;
                }

                $userRole->save();
            }

            // Update inventory, IHP, OSP access arrays (implode to comma-separated strings)
            $view_inventory_access = isset($data['view_inventory_access']) ? implode(',', $data['view_inventory_access']) : '';
            $update_inventory_access = isset($data['update_inventory_access']) ? implode(',', $data['update_inventory_access']) : '';
            $view_ihp_access = isset($data['view_ihp_access']) ? implode(',', $data['view_ihp_access']) : '';
            $update_ihp_access = isset($data['update_ihp_access']) ? implode(',', $data['update_ihp_access']) : '';
            $view_osp_access = isset($data['view_osp_access']) ? implode(',', $data['view_osp_access']) : '';
            $update_osp_access = isset($data['update_osp_access']) ? implode(',', $data['update_osp_access']) : '';

            User::where('id', $userid)->update([
                'view_inventory_access' => $view_inventory_access,
                'update_inventory_access' => $update_inventory_access,
                'view_ihp_access' => $view_ihp_access,
                'update_ihp_access' => $update_ihp_access,
                'view_osp_access' => $view_osp_access,
                'update_osp_access' => $update_osp_access,
            ]);

            return redirect()->back()->with('flash_message_success', 'Employee Roles Updated Successfully!');
        }

        $title = "Update Employee Role";
        $userinfo = User::where('id', $userid)->first();
        $userinfo = json_decode(json_encode($userinfo), true);

        /*
         | The screen used to be one flat list of every module, which is 69
         | checkboxes in a row with nothing to tell the admin where one part
         | of the system ends and the next begins. The sidebar already groups
         | them two deep, so the same grouping is used here: a module's parent
         | is the section it belongs to.
         |
         | Anything whose parent cannot be resolved — a module hung off a
         | parent that was removed or is itself a child — lands in "Others"
         | rather than vanishing from the screen.
         */
        $parents = Module::where('parent_id', 'ROOT')->get()->keyBy('id');
        $groups  = [];

        foreach ($getModules as $module) {
            $parent = $parents->get($module['parent_id']);

            $key = $parent ? $parent->id : 'others';

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'name'    => $parent ? $parent->name : 'Others',
                    'icon'    => $parent && $parent->icon ? $parent->icon : 'fa fa-folder-o',
                    // Others sits last whatever its members' sort orders are.
                    'sort'    => $parent ? (int) $parent->sortorder : PHP_INT_MAX,
                    'modules' => [],
                ];
            }

            $groups[$key]['modules'][] = $module;
        }

        // Sidebar order, then the module order inside each section.
        uasort($groups, function ($a, $b) {
            return $a['sort'] === $b['sort']
                ? strcmp($a['name'], $b['name'])
                : $a['sort'] - $b['sort'];
        });

        foreach ($groups as $key => $group) {
            usort($groups[$key]['modules'], function ($a, $b) {
                return (int) $a['sortorder'] === (int) $b['sortorder']
                    ? strcmp($a['name'], $b['name'])
                    : (int) $a['sortorder'] - (int) $b['sortorder'];
            });
        }

        return view('admin.users.update-roles')->with(compact('title', 'userid', 'getRoleDetails', 'getModules', 'groups', 'userinfo'));
    }


    public function customerRegisterRequests(Request $Request){
        Session::put('active','customerRegisterRequests'); 
        if($Request->ajax()){
            $conditions = array();
            $data = $Request->input();
            $querys = CustomerRegisterRequest::with('creator');
            if(!empty($data['name'])){
                $querys = $querys->where('name','like','%'.$data['name'].'%');
            }
            if(!empty($data['city'])){
                $querys = $querys->where('cities','like','%'.$data['city'].'%');
            }
            if(!empty($data['linked_executive']) && $data['linked_executive'] !="All"){
                $querys = $querys->where('created_by',$data['linked_executive']);
            }
            if(!empty($data['status']) && $data['status'] !="All"){
                $querys = $querys->where('status','like','%'.$data['status'].'%');
            }
            $iDisplayLength = intval($_REQUEST['length']);
            $iDisplayStart = intval($_REQUEST['start']);
            $iDisplayLength = $iDisplayLength < 0 ? $iTotalRecords : $iDisplayLength; 
            $iTotalRecords = $querys->where($conditions)->count();
            $querys =  $querys->where($conditions)
                        ->skip($iDisplayStart)->take($iDisplayLength)
                        ->OrderBy('customer_register_requests.id','DESC')
                        ->get();
            $sEcho = intval($_REQUEST['draw']);
            $records = array();
            $records["data"] = array(); 
            $end = $iDisplayStart + $iDisplayLength;
            $end = $end > $iTotalRecords ? $iTotalRecords : $end;
            $i=$iDisplayStart;
            $querys=json_decode( json_encode($querys), true);
            foreach($querys as $regis_req){ 
                $actionValues = '
                    <a title="View Details" class="btn btn-sm blue margin-top-10 view-details-btn" href="javascript:;" data-id="'.$regis_req['id'].'">View</a>';

                if ($regis_req['status'] == "Pending") {
                    if ($regis_req['is_verify'] == 1) {
                        $actionValues .= '
                        <a title="Create Customer" class="btn btn-sm green margin-top-10" href="'.url('/admin/add-edit-customer?empref='.$regis_req['id']).'">Add</a>';
                    } else {
                        $actionValues .= '
                        <button title="Verify First" class="btn btn-sm green margin-top-10" disabled>Add</button>';
                    }

                    $actionValues .= '
                    <a 
    title="Close Request" 
    class="btn btn-sm red margin-top-10 open-close-modal-btn" 
    href="javascript:;" 
    data-id='.$regis_req['id'].'
>Close</a>';
                }

                $status = ucwords($regis_req['status']);

$verifiedIcon = $regis_req['is_verify'] == 1 ? ' <span class="text-success">(✔)</span>' : '';

switch ($regis_req['status']) {
    case 'Pending':
        $statusText = '<b><span class="text-danger">' . $regis_req['status'] . $verifiedIcon . '</span></b>';
        break;
    case 'Closed':
        $statusText = '<b><span>' . $regis_req['status']. '</span></b>';
        break;
    case 'Added':
        $statusText = '<b><span class="text-success">' . $regis_req['status'] . $verifiedIcon . '</span></b>';
        break;
    default:
        $statusText = '<span>' . $regis_req['status'] . $verifiedIcon . '</span>';
        break;
}


                $num = ++$i;
                $records["data"][] = array(  
                    date('d F, Y', strtotime($regis_req['created_at'])),
                    ucwords($regis_req['creator']['name']),  
                    ucwords($regis_req['name']), 
                    ucwords($regis_req['cities']),  
                    $statusText,  
                    $actionValues
                );
            }
            $records["draw"] = $sEcho;
            $records["recordsTotal"] = $iTotalRecords;
            $records["recordsFiltered"] = $iTotalRecords;
            return response()->json($records);
        }
        $title = "Customer Register Requests";
        $executives = \App\User::where('status',1)->where('type','!=','admin')->get();
        return View::make('admin.users.customer-register-requests')->with(compact('title','executives'));
    }

    public function closeCustomerRegisterRequest(Request $request, $id)
    {
        $request->validate([
            'close_remarks' => 'required|string|max:255',
        ]);

        $regisRequest = CustomerRegisterRequest::findOrFail($id);
        $regisRequest->status = 'Closed';
        $regisRequest->close_remarks = $request->close_remarks;
        $regisRequest->closed_by = auth()->user()->id;
        $regisRequest->save();

        return response()->json(['message' => 'Request closed successfully']);
    }


    public function showCustomerRegisterRequestDetails($id){
        $request = CustomerRegisterRequest::with(['creator', 'dealer', 'linkedExecutive'])->find($id);
        
        return view('admin.users.customer-register-request-details', compact('request'));
    }

    public function verifyCustomerRequest(Request $request, $id)
    {
        $customerRequest = CustomerRegisterRequest::findOrFail($id);

        if ($customerRequest->is_verify == 1 || in_array($customerRequest->status, ['Closed', 'Added'])) {
            return response()->json(['message' => 'Cannot verify this request.'], 403);
        }

        $request->validate([
            //'verify_remarks' => 'required|string|max:255',
        ]);

        $customerRequest->is_verify = 1;
        $customerRequest->verified_by = auth()->user()->id;
        $customerRequest->verify_remarks = $request->verify_remarks;
        $customerRequest->save();

        return response()->json(['message' => 'Verified successfully.']);
    }

    public function downloadAppManualPdf($id)
    {
        // Fetch the user
        $user = \App\User::findOrFail($id);

        // Parse the app_roles column (comma-separated string)
        $userRoleKeys = array_map('trim', explode(',', $user->app_roles));

        // Fetch matching roles from app_roles table (type = executive only)
        $roles = \DB::table('app_roles')
            ->whereIn('key', $userRoleKeys)
            ->where('type', 'executive')
            ->orderBy('sort_order', 'ASC')
            ->get();

        // Load the blade view and pass data
        $pdf = \PDF::loadView('admin.users.pdf.app_manual', [
            'user'  => $user,
            'roles' => $roles,
        ]);

        $pdf->setPaper('A4', 'portrait');

        return $pdf->download('App_Manual_' . str_replace(' ', '_', $user->name) . '.pdf');
    }

    public function getCitiesBySubRegions(Request $request)
    {
        try {
            $subRegionIds = $request->input('sub_region_ids', []);

            if (empty($subRegionIds)) {
                return response()->json(['status' => false, 'data' => []]);
            }

            $cities = DB::table('region_cities')
                ->whereIn('region_id', $subRegionIds)
                ->orderBy('region_id')
                ->orderBy('city')
                ->get(['region_id', 'city']);

            // Group by sub_region_id (which is region_id in region_cities table)
            $grouped = [];
            foreach ($cities as $cityRow) {
                $grouped[$cityRow->region_id][] = $cityRow->city;
            }

            return response()->json(['status' => true, 'data' => $grouped]);

        } catch (\Exception $e) {
            return response()->json(['status' => false, 'data' => [], 'message' => $e->getMessage()]);
        }
    }

}
