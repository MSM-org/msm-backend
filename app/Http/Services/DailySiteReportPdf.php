<?php

namespace App\Http\Services;

use App\Models\DailySiteReport;
use App\Models\DailySiteReportFile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use RuntimeException;

class DailySiteReportPdf
{
    public function render(DailySiteReport $report, ?User $editor = null): string
    {
        $pdf = new Mpdf(['tempDir' => storage_path('framework/cache/site-report-pdf'), 'default_font' => 'dejavusans',
            'format' => 'A4', 'margin_left' => 19, 'margin_right' => 19, 'margin_top' => 18, 'margin_bottom' => 20]);
        $pdf->SetTitle('Daily Site Report');
        if ($report->status === 'approved' && ! $editor) {
            $pages = $pdf->setSourceFile(Storage::disk('local')->path($report->amended_pdf_path ?? $report->submitted_pdf_path));
            for ($page = 1; $page <= $pages; $page++) {
                $pdf->AddPage();
                $pdf->useTemplate($pdf->importPage($page));
            }
            $pdf->AddPage();
            $pdf->WriteHTML(view('daily-site-report-approval', compact('report'))->render());

            return $pdf->OutputBinaryData();
        }
        $pdf->showImageErrors = true;
        $signature = $this->embed($pdf, $report->files->firstWhere('category', 'signature'), 78, 24);
        $photos = [];
        foreach ($report->files->where('category', 'finished_work_photo')->whereIn('mime_type', ['image/jpeg', 'image/png'])->take(4) as $file) {
            $photos[] = $this->embed($pdf, $file, 76, 77);
        }
        $pdf->SetHTMLFooter('<div style="font-size:8pt;color:#526579;text-align:right">Daily Site Report &nbsp; | &nbsp; '.$report->id.' &nbsp; | &nbsp; {PAGENO} / {nbpg}</div>');
        $pdf->WriteHTML(view('daily-site-report', compact('report', 'signature', 'photos', 'editor'))->render());

        return $pdf->OutputBinaryData();
    }

    /** @return array{key: string, width: float, height: float} */
    private function embed(Mpdf $pdf, DailySiteReportFile $file, int $maxWidth, int $maxHeight): array
    {
        $bytes = Storage::disk('local')->get($file->path);
        $dimensions = $bytes ? getimagesizefromstring($bytes) : false;
        if (! $dimensions) {
            throw new RuntimeException('A report image could not be read.');
        }
        [$width, $height] = $dimensions;
        $scale = min($maxWidth / $width, $maxHeight / $height);
        $key = 'report_image_'.$file->id;
        $pdf->imageVars[$key] = $bytes;

        return ['key' => $key, 'width' => round($width * $scale, 2), 'height' => round($height * $scale, 2)];
    }
}
