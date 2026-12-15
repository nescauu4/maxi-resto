<?php

namespace Tests\Feature;

use App\Support\EscPos;
use PHPUnit\Framework\TestCase;

class EscPosTest extends TestCase
{
    public function test_portuguese_text_uses_the_printer_code_page_and_never_carries_commands(): void
    {
        $this->assertSame("P\x84o com feij\x84o \x80", EscPos::encode('Pão com feijão Ç', 'cp860'));
        $this->assertSame("P\xC6o \xD5 n\xA7", EscPos::encode('Pão € nº', 'cp858'));
        $this->assertSame('Pao EUR no 2 x', EscPos::encode('Pão € nº 2 ×', 'ascii'));
        $this->assertSame('?', EscPos::encode('😀', 'cp860'));
        // Decomposed accents (from some keyboards) become the same printed letter.
        $this->assertSame("\x84", EscPos::encode("a\u{0303}", 'cp860'));
        // A name or note with control characters cannot send commands (cut, drawer) to the printer.
        $this->assertSame('Pratop0V', EscPos::encode("Prato\x1Bp0\x1DV\x00", 'ascii'));
        $this->assertSame('1 250,00 MZN', EscPos::encode("1\u{202F}250,00\u{00A0}MZN", 'ascii'));
    }

    public function test_rows_fit_the_paper(): void
    {
        $paper = (new EscPos(32, 'ascii'))->line(str_repeat('palavra ', 10))->pair('Hamburguer com batata frita e salada da casa', '1 250,00 MZN')
            ->pair('Total', '9,00 MZN')->big()->center('#12')->big(false)->rule()->bytes();
        $rows = explode("\n", preg_replace('/\x1B@|\x1D!./s', '', $paper));
        array_pop($rows);
        foreach ($rows as $row) {
            $this->assertLessThanOrEqual(32, strlen($row), $row);
        }
        $this->assertContains('Total                   9,00 MZN', $rows);
        $this->assertContains('salada da casa      1 250,00 MZN', $rows);
        $this->assertContains('      #12', $rows);
        $this->assertSame(str_repeat('-', 32), end($rows));
    }
}
