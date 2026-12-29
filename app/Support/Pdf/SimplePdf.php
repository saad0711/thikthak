<?php

namespace App\Support\Pdf;

/**
 * A small one-page PDF writer, enough for receipts without a PDF library.
 *
 * It uses the Helvetica fonts every PDF reader has built in, so nothing is
 * embedded. Positions are in points (1/72 inch) measured from the TOP-LEFT
 * corner, like a web page; the writer flips them to PDF's bottom-left origin.
 * Text is converted to the Windows-1252 character set those fonts use, so
 * characters outside it (such as ৳) print as "?": write amounts as "BDT".
 */
class SimplePdf
{
    /** Helvetica and Helvetica-Bold character widths (per 1000 units) for ASCII 32–126. */
    private const WIDTHS = [
        false => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        true => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** @var array<int, string> PDF drawing operators for the page */
    private array $operations = [];

    public function __construct(
        private readonly float $width = 595.28,   // A4
        private readonly float $height = 841.89,
    ) {}

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb  colour, each part 0–1
     */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0.11, 0.1, 0.09]): static
    {
        $this->operations[] = sprintf(
            'BT /%s %.2F Tf %s rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
            $bold ? 'F2' : 'F1', $size, $this->colour($rgb), $x, $this->height - $y, $this->escape($text),
        );

        return $this;
    }

    /**
     * Text whose right edge sits at $right (for amounts in a column).
     *
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    public function textRight(float $right, float $y, string $text, float $size = 10, bool $bold = false, array $rgb = [0.11, 0.1, 0.09]): static
    {
        return $this->text($right - self::textWidth($text, $size, $bold), $y, $text, $size, $bold, $rgb);
    }

    /**
     * A filled rectangle; ($x, $y) is its top-left corner.
     *
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    public function rect(float $x, float $y, float $width, float $height, array $rgb): static
    {
        $this->operations[] = sprintf('%s rg %.2F %.2F %.2F %.2F re f', $this->colour($rgb), $x, $this->height - $y - $height, $width, $height);

        return $this;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    public function line(float $x1, float $y1, float $x2, float $y2, array $rgb = [0.85, 0.83, 0.81], float $thickness = 0.75): static
    {
        $this->operations[] = sprintf(
            '%s RG %.2F w %.2F %.2F m %.2F %.2F l S',
            $this->colour($rgb), $thickness, $x1, $this->height - $y1, $x2, $this->height - $y2,
        );

        return $this;
    }

    /**
     * The finished PDF file. Each object's byte offset goes in the cross-reference
     * table ("xref") at the end, which is how readers find the objects.
     */
    public function output(string $title = ''): string
    {
        $content = implode("\n", $this->operations);

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>', $this->width, $this->height),
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
            7 => '<< /Title ('.$this->escape($title).') /Producer (ThikThak) /CreationDate (D:'.now()->format('YmdHis').') >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        return $pdf.'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R /Info 7 0 R >>'."\n"
            .'startxref'."\n".$xref."\n".'%%EOF'."\n";
    }

    /**
     * How wide a line of text prints, in points.
     */
    public static function textWidth(string $text, float $size, bool $bold = false): float
    {
        $units = 0;
        foreach (str_split(self::toWinAnsi($text)) as $char) {
            $code = ord($char);
            $units += match (true) {
                $code >= 32 && $code <= 126 => self::WIDTHS[$bold][$code - 32],
                $code === 0x97 => 1000,        // em dash
                $code === 0xB7 => 278,         // middle dot
                default => 556,
            };
        }

        return $units * $size / 1000;
    }

    private static function toWinAnsi(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * Text inside a PDF string: backslashes and brackets are escaped.
     */
    private function escape(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F]/', ' ', self::toWinAnsi($text));

        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private function colour(array $rgb): string
    {
        return sprintf('%.3F %.3F %.3F', ...$rgb);
    }
}
