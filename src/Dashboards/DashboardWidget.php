<?php

namespace Ssjowowo\FilamentReportSuite\Dashboards;

/**
 * A report shown on a dashboard.
 */
final readonly class DashboardWidget
{
    public const int DEFAULT_ROWS = 10;

    public function __construct(
        public int $reportId,
        public WidgetDisplay $display = WidgetDisplay::Table,
        public bool $fullWidth = false,
        public int $rows = self::DEFAULT_ROWS,
        public ?string $heading = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            reportId: (int) ($data['report_id'] ?? 0),
            display: WidgetDisplay::tryFrom((string) ($data['display'] ?? '')) ?? WidgetDisplay::Table,
            fullWidth: (bool) ($data['full_width'] ?? false),
            rows: max(1, min(100, (int) ($data['rows'] ?? self::DEFAULT_ROWS))),
            heading: filled($data['heading'] ?? null) ? (string) $data['heading'] : null,
        );
    }

    /**
     * @return array{report_id: int, display: string, full_width: bool, rows: int, heading: string|null}
     */
    public function toArray(): array
    {
        return [
            'report_id' => $this->reportId,
            'display' => $this->display->value,
            'full_width' => $this->fullWidth,
            'rows' => $this->rows,
            'heading' => $this->heading,
        ];
    }
}
