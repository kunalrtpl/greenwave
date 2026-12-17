<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\PackingType;
use App\Services\PackingCurrentStockService;
use Illuminate\Http\Request;
use Mpdf\Mpdf;
use Session;

/**
 * Current Stock Position → Packing Material.
 *
 * Shaped like App\Http\Controllers\Admin\CurrentStockController, its
 * finished-product counterpart: the same filters, the same blank state, the
 * same PDF furniture. The two sit side by side in the menu, so a desk
 * moving between them should not have to learn a second screen.
 */
class PackingCurrentStockController extends Controller
{
    /** @var PackingCurrentStockService */
    protected $reports;

    public function __construct(PackingCurrentStockService $reports)
    {
        $this->reports = $reports;
    }

    public function index(Request $request)
    {
        Session::put('active', 'packingCurrentStock');

        $data   = $this->filters($request);
        $report = null;
        $error  = null;

        if ($data['ran']) {
            $error = $this->reasonNotToRun($data);

            if (!$error) {
                $report = $this->reports->generate($data['packing_type_id']);
            }
        }

        $title    = 'Packing Material (Current Stock Position)';
        $packings = PackingType::orderBy('name')->get();

        return view('admin.reports.packing_current_stock')
            ->with(compact('title', 'packings', 'data', 'report', 'error'));
    }

    public function downloadPdf(Request $request)
    {
        $data  = $this->filters($request);
        $error = $this->reasonNotToRun($data);

        if ($error) {
            return redirect()->to('admin/current-stock/packing-material?' . http_build_query($data))
                ->with('flash_message_error', $error);
        }

        $this->needMemory(256);

        $report = $this->reports->generate($data['packing_type_id']);

        $html = view('reports.packing_current_stock_pdf', compact('report'))->render();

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

        $mpdf->SetTitle('Packing Material — Current Stock Position');
        $mpdf->SetAuthor('Greenwave');

        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; Packing Material Stock</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = 'packing-current-stock-'
            . ($data['packing_type_id']
                ? str_slug(optional(PackingType::find($data['packing_type_id']))->name ?: $data['packing_type_id'])
                : 'all-packing')
            . '-' . $report['as_on']->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    private function filters(Request $request)
    {
        $scope = $request->input('scope') === 'packing' ? 'packing' : 'all';

        return [
            'scope'           => $scope,
            'packing_type_id' => $scope === 'packing' ? $request->input('packing_type_id') : null,
            /*
             | The sheet always draws. "What have we got right now" is the
             | whole question this page answers, and across everything is
             | the answer most often wanted — so it opens on that rather
             | than on a prompt to ask for it.
             |
             | Kept as a flag rather than dropped: the error path still has
             | to render the form with no sheet under it.
             */
            'ran'             => true,
        ];
    }

    private function reasonNotToRun(array $data)
    {
        if ($data['scope'] === 'packing' && empty($data['packing_type_id'])) {
            return 'Choose a packing type, or switch to All Packing Material.';
        }

        if ($data['packing_type_id'] && !PackingType::where('id', $data['packing_type_id'])->exists()) {
            return 'That packing type no longer exists.';
        }

        return null;
    }
}
