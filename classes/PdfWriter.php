<?php

declare(strict_types=1);

/**
 * From-scratch, single-page PDF generator writing raw PDF 1.4 syntax
 * directly (objects, content stream, xref table, trailer) — no library,
 * consistent with the rest of this project's no-Composer approach on
 * shared hosting. Uses only the standard 14 PDF base fonts (Helvetica /
 * Helvetica-Bold here), so there's no font embedding to worry about.
 *
 * Deliberately single-page: invoices and receipts are short documents
 * that always fit on one A4 page in this system. Content that runs past
 * the bottom margin is simply not a case this class handles — there's no
 * pagination logic. Good enough for its one job; not a general-purpose
 * PDF library.
 *
 * Coordinates passed to text()/line()/rect() are "distance from the top
 * of the page" in points, which is the natural way to think about a
 * document layout — this class flips them to PDF's bottom-left origin
 * internally.
 */
class PdfWriter
{
    private float $width = 595.28;  // A4 in points
    private float $height = 841.89;
    private string $content = '';

    private const FONT_REGULAR = 'F1';
    private const FONT_BOLD = 'F2';

    public function text(float $x, float $yFromTop, string $text, bool $bold = false, float $size = 10): void
    {
        $font = $bold ? self::FONT_BOLD : self::FONT_REGULAR;
        $y = $this->height - $yFromTop;
        $escaped = $this->escapeText($text);

        $this->content .= sprintf(
            "BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n",
            $font,
            $size,
            $x,
            $y,
            $escaped
        );
    }

    /**
     * Right-aligns text ending at $xRight by estimating string width
     * (Helvetica's average glyph width — close enough for this use case,
     * no font metrics table needed).
     */
    public function textRight(float $xRight, float $yFromTop, string $text, bool $bold = false, float $size = 10): void
    {
        $estimatedWidth = strlen($text) * $size * ($bold ? 0.56 : 0.5);
        $this->text($xRight - $estimatedWidth, $yFromTop, $text, $bold, $size);
    }

    public function line(float $x1, float $y1FromTop, float $x2, float $y2FromTop, float $widthPt = 0.75): void
    {
        $y1 = $this->height - $y1FromTop;
        $y2 = $this->height - $y2FromTop;
        $this->content .= sprintf("%.2f w %.2f %.2f m %.2f %.2f l S\n", $widthPt, $x1, $y1, $x2, $y2);
    }

    public function rect(float $x, float $yFromTop, float $w, float $h, bool $fill = false, ?array $fillColorRgb = null): void
    {
        $y = $this->height - $yFromTop - $h;
        if ($fill && $fillColorRgb) {
            [$r, $g, $b] = $fillColorRgb;
            $this->content .= sprintf("%.3f %.3f %.3f rg\n", $r / 255, $g / 255, $b / 255);
            $this->content .= sprintf("%.2f %.2f %.2f %.2f re f\n", $x, $y, $w, $h);
            $this->content .= "0 0 0 rg\n"; // reset fill to black for subsequent text
        } else {
            $this->content .= sprintf("%.2f %.2f %.2f %.2f re S\n", $x, $y, $w, $h);
        }
    }

    public function pageWidth(): float
    {
        return $this->width;
    }

    /**
     * Assembles the final PDF byte string.
     */
    public function output(): string
    {
        $objects = [];

        $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[] = sprintf(
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>",
            $this->width,
            $this->height
        );
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $stream = $this->content;
        $objects[] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $i => $body) {
            $num = $i + 1;
            $offsets[$num] = strlen($pdf);
            $pdf .= "$num 0 obj\n$body\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;

        $pdf .= "xref\n0 $count\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\n";
        $pdf .= "startxref\n$xrefOffset\n%%EOF";

        return $pdf;
    }

    private function escapeText(string $text): string
    {
        // Best-effort UTF-8 -> Windows-1252 (WinAnsiEncoding is close
        // enough to Latin-1/CP1252 for the base-14 fonts). Anything that
        // doesn't map cleanly is dropped rather than corrupting the PDF.
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        } else {
            $text = preg_replace('/[^\x20-\x7E]/', '', $text) ?? $text;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
