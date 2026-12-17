<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MovementAnalysisService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mpdf\Mpdf;
use Session;

/**
 * Reports → Movement Analysis.
 *
 * One product, one date range, and every movement of its stock in between:
 * what was on the floor on the first day, what came in, what went out, and
 * what is left — the register the stores desk used to keep by hand.
 *
 * The filters travel in the query string rather than in a POST, so a
 * generated report can be bookmarked, reloaded and handed to the PDF route
 * without being regenerated from a different form.
 */
class MovementAnalysisController extends Controller
{
    /** @var MovementAnalysisService */
    protected $reports;

    public function __construct(MovementAnalysisService $reports)
    {
        $this->reports = $reports;
    }

    /**
     * The form, and the report underneath it once a product has been chosen.
     */
    public function index(Request $request)
    {
        Session::put('active', 'movementAnalysis');

        $data   = $this->filters($request);
        $report = null;
        $error  = null;

        if (!empty($data['product_id'])) {
            $error = $this->reasonNotToRun($data);

            if (!$error) {
                $report = $this->reports->generate($data['product_id'], $data['from'], $data['to']);
            }
        }

        $title    = 'Finished Products (Movement Analysis)';
        $products = products();

        return view('admin.reports.movement_analysis')
            ->with(compact('title', 'products', 'data', 'report', 'error'));
    }

    /**
     * The same report as a PDF.
     *
     * Rendered from its own view rather than from the screen's, because a
     * sheet that will be printed and filed wants the letterhead and the
     * page furniture the rest of the reports use.
     */
    public function downloadPdf(Request $request)
    {
        $data  = $this->filters($request);
        $error = empty($data['product_id'])
            ? 'Choose a product first.'
            : $this->reasonNotToRun($data);

        if ($error) {
            return redirect()->to('admin/movement-analysis/finished-products?' . http_build_query($data))
                ->with('flash_message_error', $error);
        }

        $this->needMemory(256);

        $report = $this->reports->generate($data['product_id'], $data['from'], $data['to']);

        $html = view('reports.movement_analysis_pdf', compact('report'))->render();

        $mpdf = new Mpdf([
            'mode'              => 'utf-8',
            'format'            => 'A4',
            'orientation'       => 'P',
            'margin_top'        => 12,
            'margin_bottom'     => 14,
            'margin_left'       => 10,
            'margin_right'      => 10,
            'default_font'      => 'dejavusans',
            'default_font_size' => 9,
            'tempDir'           => storage_path('app/mpdf-temp'),
        ]);

        $mpdf->SetTitle('Movement Analysis');
        $mpdf->SetAuthor('Greenwave');

        // Same palette as the sheet itself, so the footer does not read as
        // a strip borrowed from another report.
        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; Movement Analysis</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = 'movement-analysis-'
            . str_slug(optional($report['product'])->product_code ?: $data['product_id'])
            . '-' . $report['from']->format('Ymd') . '-' . $report['to']->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * What was asked for: this month so far, unless told otherwise.
     *
     * Neither end may run past today. Nothing has moved tomorrow, so a
     * range reaching into next week only adds empty days to the sheet and
     * makes the closing figure read like a forecast. The date boxes stop
     * at today as well; this is the same rule for a typed URL.
     *
     * The clamp lives here rather than in the service, which answers for
     * whatever range it is handed — right for a report built from a
     * ledger, and it is the screen that decides which ranges it offers.
     */
    private function filters(Request $request)
    {
        $today = Carbon::now()->startOfDay();

        $from = $request->input('from') ?: $today->copy()->startOfMonth()->toDateString();
        $to   = $request->input('to') ?: $today->toDateString();

        return [
            'product_id' => $request->input('product_id'),
            'from'       => $this->noLaterThanToday($from, $today),
            'to'         => $this->noLaterThanToday($to, $today),
        ];
    }

    /** A date pulled back to today when it reaches past it. */
    private function noLaterThanToday($date, Carbon $today)
    {
        try {
            $parsed = Carbon::parse($date)->startOfDay();
        } catch (\Exception $e) {
            // Not a date at all — handed on untouched, so reasonNotToRun()
            // can say so in words rather than being pre-empted here.
            return $date;
        }

        return $parsed->gt($today) ? $today->toDateString() : $parsed->toDateString();
    }

    /**
     * Why this report cannot be run, or null when it can.
     *
     * Said in a sentence rather than as a validation error, because the
     * only two things that can be wrong here are a range the wrong way
     * round and a date that is not a date.
     */
    private function reasonNotToRun(array $data)
    {
        foreach (['from' => 'From', 'to' => 'To'] as $key => $label) {
            try {
                Carbon::parse($data[$key]);
            } catch (\Exception $e) {
                return 'The ' . $label . ' date is not a date.';
            }
        }

        if (Carbon::parse($data['from'])->gt(Carbon::parse($data['to']))) {
            return 'The From date is after the To date.';
        }

        return null;
    }
}
