<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\RawMaterial;
use App\Services\RawMaterialCurrentStockService;
use Illuminate\Http\Request;
use Mpdf\Mpdf;
use Session;

/**
 * Current Stock Position → Raw Material.
 *
 * Shaped like its two counterparts —
 * App\Http\Controllers\Admin\CurrentStockController (finished product) and
 * PackingCurrentStockController — with the same filters, the same blank
 * state and the same PDF furniture. The three sit together in the menu, so
 * a desk moving between them should not have to learn a third screen.
 */
class RawMaterialCurrentStockController extends Controller
{
    /** @var RawMaterialCurrentStockService */
    protected $reports;

    public function __construct(RawMaterialCurrentStockService $reports)
    {
        $this->reports = $reports;
    }

    public function index(Request $request)
    {
        Session::put('active', 'rawMaterialCurrentStock');

        $data   = $this->filters($request);
        $report = null;
        $error  = null;

        if ($data['ran']) {
            $error = $this->reasonNotToRun($data);

            if (!$error) {
                $report = $this->reports->generate($data['raw_material_id']);
            }
        }

        $title     = 'Raw Material (Current Stock Position)';
        $materials = RawMaterial::orderBy('name')->get();

        return view('admin.reports.raw_material_current_stock')
            ->with(compact('title', 'materials', 'data', 'report', 'error'));
    }

    public function downloadPdf(Request $request)
    {
        $data  = $this->filters($request);
        $error = $this->reasonNotToRun($data);

        if ($error) {
            return redirect()->to('admin/current-stock/raw-material?' . http_build_query($data))
                ->with('flash_message_error', $error);
        }

        $this->needMemory(256);

        $report = $this->reports->generate($data['raw_material_id']);

        $html = view('reports.raw_material_current_stock_pdf', compact('report'))->render();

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

        $mpdf->SetTitle('Raw Material — Current Stock Position');
        $mpdf->SetAuthor('Greenwave');

        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; Raw Material Stock</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = 'raw-material-current-stock-'
            . ($data['raw_material_id']
                ? str_slug(optional(RawMaterial::find($data['raw_material_id']))->name ?: $data['raw_material_id'])
                : 'all-raw-material')
            . '-' . $report['as_on']->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    private function filters(Request $request)
    {
        $scope = $request->input('scope') === 'material' ? 'material' : 'all';

        return [
            'scope'           => $scope,
            'raw_material_id' => $scope === 'material' ? $request->input('raw_material_id') : null,
            /*
             | The sheet always draws. "What have we got right now" is the
             | whole question this page answers, and across everything is
             | the answer most often wanted — so it opens on that rather
             | than on a prompt to ask for it.
             */
            'ran'             => true,
        ];
    }

    private function reasonNotToRun(array $data)
    {
        if ($data['scope'] === 'material' && empty($data['raw_material_id'])) {
            return 'Choose a raw material, or switch to All Raw Material.';
        }

        if ($data['raw_material_id'] && !RawMaterial::where('id', $data['raw_material_id'])->exists()) {
            return 'That raw material no longer exists.';
        }

        return null;
    }
}
