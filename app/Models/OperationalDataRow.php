<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Read-only rows over existing transactions; no physical table or duplicate stock. */
class OperationalDataRow extends Model
{
    protected $table = 'operational_data_rows';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = ['*'];

    public function save(array $options = [])
    {
        throw new \LogicException('Operational data rows are read-only.');
    }

    public function delete()
    {
        throw new \LogicException('Operational data rows are read-only.');
    }
}
