<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** IT-20261224-001: menjalankan tes mesin statistik Technical & Risk supaya ikut di CI. */
class TerminalStatistikRisikoTest extends TestCase
{
    public function test_statistik_risiko_terminal(): void
    {
        $proses = new Process(['node', '--test', dirname(__DIR__).'/js/terminal-statistik-risiko.test.mjs']);
        $proses->run();

        $this->assertTrue($proses->isSuccessful(), $proses->getOutput());
    }
}
