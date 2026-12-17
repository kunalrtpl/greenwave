<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Product;
use App\Services\CurrentStockService;
use Illuminate\Http\Request;
use Mpdf\Mpdf;
use Session;

/**
 * Reports → Product Current Stock (Finished Product).
 *
 * What is on the floor as on today — every product, or one of them — with
 * the batches making each total up underneath it.
 *
 * Unlike Movement Analysis this takes no date range. "As on current date"
 * is the whole point: the figures come from what the stock tables hold now,
 * not from replaying a ledger to a chosen day. Offering a date box would
 * promise a back-dated balance the report cannot actually work out.
 *
 * Filters travel in the query string so a generated sheet can be bookmarked
 * and handed to the PDF route unchanged.
 */
class CurrentStockController extends Controller
{
    /** @var CurrentStockService */
    protected $reports;

    public function __construct(CurrentStockService $reports)
    {
        $this->reports = $reports;
    }

    /** The form, with the sheet underneath it once it has been run. */
    public function index(Request $request)
    {
        Session::put('active', 'productCurrentStock');

        $data   = $this->filters($request);
        $report = null;
        $error  = null;

        if ($data['ran']) {
            $error = $this->reasonNotToRun($data);

            if (!$error) {
                $report = $this->reports->generate($data['product_id']);
            }
        }

        $title    = 'Finished Products (Current Stock Position)';
        $products = products();

        return view('admin.reports.product_current_stock')
            ->with(compact('title', 'products', 'data', 'report', 'error'));
    }

    /** The same sheet as a PDF. */
    public function downloadPdf(Request $request)
    {
        $data  = $this->filters($request);
        $error = $this->reasonNotToRun($data);

        if ($error) {
            return redirect()->to('admin/current-stock/finished-products?' . http_build_query($data))
                ->with('flash_message_error', $error);
        }

        $this->needMemory(256);

        $report = $this->reports->generate($data['product_id']);

        $html = view('reports.product_current_stock_pdf', compact('report'))->render();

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

        $mpdf->SetTitle('Product Current Stock');
        $mpdf->SetAuthor('Greenwave');

        $mpdf->SetHTMLFooter(
            '<table width="100%" style="border-top:0.6px solid #d9e2dd; font-size:6.5px; color:#9aa8a1;">
                <tr>
                    <td style="font-weight:bold; color:#53655c;">Greenwave &bull; Product Current Stock</td>
                    <td align="center">Confidential &mdash; Internal Use Only</td>
                    <td align="right">Page {PAGENO} of {nbpg}</td>
                </tr>
            </table>'
        );

        $mpdf->WriteHTML($html);

        $name = 'product-current-stock-'
            . ($data['product_id']
                ? str_slug(optional(Product::find($data['product_id']))->product_code ?: $data['product_id'])
                : 'all-products')
            . '-' . $report['as_on']->format('Ymd') . '.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    /* ─────────────────────────── Internals ─────────────────────────── */

    /**
     * What was asked for.
     *
     * 'scope' is what the client drew at the top of the sheet: all products
     * or a selected one. It is kept as its own value rather than inferred
     * from whether a product was picked, so choosing "Selected Product" and
     * then leaving the box empty is a question the screen can answer
     * instead of silently running the whole list.
     */
    private function filters(Request $request)
    {
        $scope = $request->input('scope') === 'product' ? 'product' : 'all';

        return [
            'scope'      => $scope,
            'product_id' => $scope === 'product' ? $request->input('product_id') : null,
            /*
             | The sheet always draws. "What have we got right now" is the
             | whole question this page answers, and across everything is
             | the answer most often wanted — so it opens on that rather
             | than on a prompt to ask for it.
             |
             | Kept as a flag rather than dropped: the error path still has
             | to render the form with no sheet under it.
             */
            'ran'        => true,
        ];
    }

    /** Why this cannot be run, or null when it can. */
    private function reasonNotToRun(array $data)
    {
        if ($data['scope'] === 'product' && empty($data['product_id'])) {
            return 'Choose a product, or switch to All Products.';
        }

        if ($data['product_id'] && !Product::where('id', $data['product_id'])->exists()) {
            return 'That product no longer exists.';
        }

        return null;
    }
}
