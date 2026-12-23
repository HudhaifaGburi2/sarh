<?php

use App\Models\QuoteRequest;
use App\Quotes\QuoteExport;
use OpenSpout\Reader\XLSX\Reader;

it('exports quotation requests to Excel, with what visitors typed as text', function () {
    $quote = QuoteRequest::factory()->create(['company' => '=1+1', 'notes' => 'ملاحظة']);
    ob_start();
    QuoteExport::download(QuoteRequest::query())->sendContent();
    $path = (string) tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, ob_get_clean());

    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row;
        }
    }
    $reader->close();
    $sheet = (string) file_get_contents("zip://{$path}#xl/worksheets/sheet1.xml");
    unlink($path);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->toArray()[0])->toBe(__('quote.admin.fields.reference'))
        ->and($rows[1]->toArray())->toContain($quote->reference, '=1+1', 'ملاحظة')
        ->and($sheet)->toContain('=1+1')->not->toContain('<f>');
});
