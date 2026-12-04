<?php

namespace Ssjowowo\FilamentReportSuite\Query;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of report results. Results are read into this neutral model rather than the source's
 * model so that the application's accessors, casts and model events don't run on report data.
 */
class ReportRow extends Model
{
    public const string TABLE = 'report_suite_rows';

    public const string KEY = 'rs_key';

    protected $table = self::TABLE;

    protected $primaryKey = self::KEY;

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
