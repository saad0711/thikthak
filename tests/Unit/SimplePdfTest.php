<?php

namespace Tests\Unit;

use App\Support\Pdf\SimplePdf;
use Tests\TestCase;

class SimplePdfTest extends TestCase
{
    public function test_it_writes_a_pdf_whose_cross_reference_table_points_at_every_object(): void
    {
        $pdf = (new SimplePdf)->text(56, 60, 'Total (paid)', 12, true)->line(56, 70, 539, 70)->rect(0, 0, 100, 20, [0, 0.5, 0.5])->output('Receipt');

        $this->assertStringStartsWith("%PDF-1.4\n", $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);

        preg_match('/startxref\n(\d+)\n/', $pdf, $start);
        $this->assertSame('xref', substr($pdf, (int) $start[1], 4));

        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
        $this->assertCount(7, $offsets[1]);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertSame(($index + 1).' 0 obj', substr($pdf, (int) $offset, strlen(($index + 1).' 0 obj')));
        }

        // Brackets inside text are escaped so they don't end the PDF string early.
        $this->assertStringContainsString('(Total \\(paid\\)) Tj', $pdf);
    }

    public function test_text_width_uses_the_helvetica_metrics(): void
    {
        $this->assertEqualsWithDelta(5.56, SimplePdf::textWidth('0', 10), 0.001);
        $this->assertEqualsWithDelta(55.6, SimplePdf::textWidth('0123456789', 10), 0.001);
        $this->assertGreaterThan(SimplePdf::textWidth('Paid', 10), SimplePdf::textWidth('Paid', 10, true));
    }
}
