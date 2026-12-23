<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\RawMaterial;
use App\Services\RawMaterialMovementAnalysisService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mpdf\Mpdf;
use Session;

/**
 * Movement Analysis → Raw Material.
 *
 * The third of the set, beside MovementAnalysisController (finished
 * product) and PackingMovementAnalysisController. Same filters, same
 * blank state, same PDF furniture, so a desk moving between them is
 * reading one screen rather than three.
 */
class RawMaterialMovementAnalysisController extends Controller
{
    /** @var RawMaterialMovementAnalysisService */
    protected $reports;

    public function __construct(RawMaterialMovementAnalysisService $reports)
    {
        $this->reports = $reports;
    }

    public function index(Request $request)
    {
        Session::put('active', 'rawMaterialMovementAnalysis');

        $data   = $this->filters($request);
        $report = null;
        $error  = null;

        if (!empty($data['raw_material_id'])) {
            $error = $this->reasonNotToRun($data);

            if (!$error) {
                $report = $this->reports->generate($data['raw_material_id'], $data['from'], $data['to']);
            }
        }

        $title     = 'Raw Material (Movement Analysis)';
        $materials = RawMaterial::orderBy('name')->get();

        return view('admin.reports.raw_material_movement_analysis')
            ->with(compact('title', 'materials', 'data', 'report', 'error'));
    }

    public function downloadPdf(Request $request)
    {
        $data  = $this->filters($request);
        $error = empty($data['raw_material_id'])
            ? 'Choose a raw material first.'
            : $this->reasonNotToRun($data);

        if ($error) {
            return redirect()->to('admin/movement-analysis/raw-material?' . http_build_query($data))
                ->with('flash_message_error', $error);
        }

        $this->needMemory(256);

        $report = $this->reports->generate($data['raw_material_id'], $data['from'], $data['to']);

        $html = view('reports.raw_material_movement_analysis_pdf', compact('report'))->render();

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

        $mpdf->SetTitle('Raw Material — Movement Analysis');
        $mpdf->SetAuthor('Greenwave');

        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; Raw Material Movement Analysis</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = 'raw-material-movement-'
            . str_slug(optional($report['material'])->name ?: $data['raw_material_id'])
            . '-' . $report['from']->format('Ymd') . '-' . $report['to']->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /** This month so far, and neither end past today. */
    private function filters(Request $request)
    {
        $today = Carbon::now()->startOfDay();

        $from = $request->input('from') ?: $today->copy()->startOfMonth()->toDateString();
        $to   = $request->input('to') ?: $today->toDateString();

        return [
            'raw_material_id' => $request->input('raw_material_id'),
            'from'            => $this->noLaterThanToday($from, $today),
            'to'              => $this->noLaterThanToday($to, $today),
        ];
    }

    private function noLaterThanToday($date, Carbon $today)
    {
        try {
            $parsed = Carbon::parse($date)->startOfDay();
        } catch (\Exception $e) {
            return $date;
        }

        return $parsed->gt($today) ? $today->toDateString() : $parsed->toDateString();
    }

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

        if (!RawMaterial::where('id', $data['raw_material_id'])->exists()) {
            return 'That raw material no longer exists.';
        }

        return null;
    }
}
