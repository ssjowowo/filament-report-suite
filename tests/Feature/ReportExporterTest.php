<?php

use OpenSpout\Reader\XLSX\Reader;
use Ssjowowo\FilamentReportSuite\Exports\ReportExporter;

beforeEach(function (): void {
    $this->actingAs(createUser());

    seedBlog();

    $this->report = compileReport([
        'source' => 'post',
        'columns' => [
            ['field' => 'title'],
            ['field' => 'status'],
            ['field' => 'views', 'label' => 'Views'],
            ['field' => 'is_featured'],
            ['field' => 'published_at'],
            ['field' => 'author.name'],
        ],
        'sorts' => [['field' => 'title']],
        'limit' => 2,
    ]);

    $this->path = tempnam(sys_get_temp_dir(), 'report-suite-test');
});

afterEach(function (): void {
    @unlink($this->path);
});

it('writes CSV with a byte order mark, headings and formatted values', function (): void {
    app(ReportExporter::class)->writeCsv($this->report, $this->path);

    $contents = file_get_contents($this->path);

    expect($contents)->toStartWith("\u{FEFF}")
        ->and(array_map(str_getcsv(...), explode("\n", trim(substr($contents, 3)))))->toBe([
            ['Title', 'Status', 'Views', 'Is featured', 'Published at', 'Author › Name'],
            ['Alpha', 'Published', '100', 'Yes', '2026-01-10 09:00:00', 'Alice'],
            ['Beta', 'Draft', '20', 'No', '', 'Bob'],
        ]);
});

it('writes XLSX with numbers as numbers', function (): void {
    app(ReportExporter::class)->writeXlsx($this->report, $this->path);

    $reader = new Reader;
    $reader->open($this->path);

    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toBe(['Title', 'Status', 'Views', 'Is featured', 'Published at', 'Author › Name'])
        ->and($rows[1][0])->toBe('Alpha')
        ->and($rows[1][2])->toBe(100)
        ->and($rows[2][3])->toBe('No');
});
