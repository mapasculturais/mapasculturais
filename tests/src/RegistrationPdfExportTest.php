<?php

namespace Tests;

use FPDF;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\Process\Process;

class RegistrationPdfExportTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'registration-pdf-test-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $content);
        return $path;
    }

    private function pdf(int ...$pageWidths): string
    {
        $pdf = new FPDF();
        $pdf->SetFont('Helvetica', '', 12);
        foreach ($pageWidths as $width) {
            $pdf->AddPage('P', [$width, 200]);
            $pdf->Text(10, 10, 'Anexo');
        }
        return $this->file($pdf->Output('S'));
    }

    private function export(array $scenario, string &$errors = ''): string
    {
        $scenario['exportPDF'] = true;
        $process = proc_open([PHP_BINARY, __DIR__ . '/fixtures/registration-download.php'], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        fwrite($pipes[0], json_encode($scenario, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $content = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $errors);
        return $content;
    }

    private function pageWidths(string $content): array
    {
        $this->assertStringStartsWith('%PDF-', $content);
        $pdf = new Fpdi();
        $count = $pdf->setSourceFile(StreamReader::createByString($content));
        $widths = [];
        for ($page = 1; $page <= $count; $page++) {
            $template = $pdf->importPage($page);
            $widths[] = (int) round($pdf->getTemplateSize($template)['width']);
        }
        return $widths;
    }

    private function singlePhase(string ...$files): array
    {
        return [
            'phases' => [['id' => 10, 'name' => 'Inscrição']],
            'registrations' => [[
                'id' => 101,
                'number' => 'on-123',
                'opportunity' => 10,
                'files' => ['rfc_1' => $files],
            ]],
            'requested' => 0,
        ];
    }

    public function testExportsPdfsFromAccessibleDataCollectionPhasesOfTheSameRegistration(): void
    {
        $otherFormat = $this->file('Outro formato de anexo');
        $scenario = [
            'phases' => [
                ['id' => 10, 'name' => 'Inscrição'],
                ['id' => 20, 'name' => 'Habilitação'],
                ['id' => 30, 'name' => 'Outra coleta'],
                ['id' => 40, 'name' => 'Avaliação', 'isDataCollection' => false],
                ['id' => 50, 'name' => 'Outra oportunidade'],
            ],
            'phaseIds' => [10, 20, 30, 40],
            'registrations' => [
                ['id' => 101, 'number' => 'on-123', 'opportunity' => 10, 'files' => ['rfc_1' => [$this->pdf(110), $otherFormat]]],
                ['id' => 102, 'number' => 'on-123', 'opportunity' => 20, 'files' => ['rfc_2' => $this->pdf(120, 125)]],
                ['id' => 103, 'number' => 'on-123', 'opportunity' => 30, 'files' => ['rfc_3' => $this->pdf(130)], 'canView' => false],
                ['id' => 104, 'number' => 'on-123', 'opportunity' => 40, 'files' => ['rfc_4' => $this->pdf(140)]],
                ['id' => 105, 'number' => 'on-123', 'opportunity' => 50, 'files' => ['rfc_5' => $this->pdf(150)]],
                ['id' => 106, 'number' => 'on-456', 'opportunity' => 10, 'files' => ['rfc_6' => $this->pdf(160)]],
            ],
            'mimeTypes' => [$otherFormat => 'text/plain'],
            'requested' => 0,
        ];

        $this->assertSame([210, 110, 120, 125], $this->pageWidths($this->export($scenario)));
        $scenario['requested'] = 1;
        $this->assertSame([210, 120, 125, 110], $this->pageWidths($this->export($scenario)));
    }

    public function testExportsEveryPageOfAPdfWithCompressedReferences(): void
    {
        if ((new Process(['qpdf', '--version']))->run() !== 0) {
            $this->markTestSkipped('QPDF é necessário para gerar o anexo com referências comprimidas.');
        }

        $compressed = $this->file('');
        (new Process(['qpdf', '--object-streams=generate', $this->pdf(130, 140), $compressed]))->mustRun();
        $scenario = $this->singlePhase($this->pdf(110), $compressed, $this->pdf(150));

        $errors = '';
        $this->assertSame([210, 110, 130, 140, 150], $this->pageWidths($this->export($scenario, $errors)));
        $this->assertSame('', $errors);
    }

    public function testReturnsAnErrorWhenAnAttachmentCannotBeImported(): void
    {
        $broken = $this->file("%PDF-1.4\nAnexo inválido");
        $scenario = $this->singlePhase($this->pdf(110), $broken);

        $errors = '';
        $response = $this->export($scenario, $errors);
        $this->assertStringStartsWith('{', $response);
        $result = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(500, $result['status']);
        $this->assertFalse($result['data']['success']);
        $this->assertStringContainsString(basename($broken), $errors);
    }

    public function testReturnsAnErrorWhenAnAttachmentIsMissingFromStorage(): void
    {
        $missing = $this->pdf(130);
        unlink($missing);
        $scenario = $this->singlePhase($this->pdf(110), $missing);

        $errors = '';
        $response = $this->export($scenario, $errors);
        $this->assertStringStartsWith('{', $response);
        $result = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(500, $result['status']);
        $this->assertFalse($result['data']['success']);
        $this->assertStringContainsString(basename($missing), $errors);
    }
}
