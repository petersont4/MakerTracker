<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Project;
use App\Models\SiteSetting;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The PDF files to send to a customer. */
class Pdf
{
    public static function estimate(Project $project): StreamedResponse
    {
        return self::download('estimate-'.(Str::slug($project->name) ?: $project->id).'.pdf', self::estimateHtml($project));
    }

    public static function invoice(Invoice $invoice): StreamedResponse
    {
        return self::download("invoice-{$invoice->number}.pdf", self::invoiceHtml($invoice));
    }

    public static function estimateHtml(Project $project): string
    {
        return self::html(['project' => $project, 'invoice' => null, 'lines' => $project->priceLines()]);
    }

    public static function invoiceHtml(Invoice $invoice): string
    {
        return self::html(['project' => $invoice->project, 'invoice' => $invoice, 'lines' => $invoice->lines]);
    }

    /** @param  array<string, mixed>  $data */
    private static function html(array $data): string
    {
        return view('documents.pdf', [...$data, 'settings' => SiteSetting::current(), 'logo' => self::logo()])->render();
    }

    private static function download(string $name, string $html): StreamedResponse
    {
        $cache = storage_path('framework/cache/pdf');
        File::ensureDirectoryExists($cache);

        $pdf = new Dompdf(new Options([
            // This font has the letters of most languages.
            'defaultFont' => 'DejaVu Sans',
            'fontCache' => $cache,
            'tempDir' => sys_get_temp_dir(),
            'isRemoteEnabled' => false,
        ]));
        $pdf->setPaper('letter');
        $pdf->loadHtml($html);
        $pdf->render();

        return response()->streamDownload(fn () => print ($pdf->output()), $name, ['Content-Type' => 'application/pdf']);
    }

    /** The logo itself, because the PDF can't load files. */
    private static function logo(): ?string
    {
        $path = SiteSetting::current()->logo;
        $disk = Storage::disk(SiteSetting::LOGO_DISK);

        return $path === null || ! $disk->exists($path)
            ? null
            : 'data:'.$disk->mimeType($path).';base64,'.base64_encode($disk->get($path));
    }
}
