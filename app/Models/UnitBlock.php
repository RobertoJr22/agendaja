<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Datas em que uma unidade não se pode reservar (obras, manutenção). Dias inclusivos. */
class UnitBlock extends Model
{
    protected $fillable = ['business_id', 'unit_id', 'starts_on', 'ends_on', 'reason'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function label(): string
    {
        $from = $this->starts_on->translatedFormat('j M');

        return $this->starts_on->equalTo($this->ends_on) ? $from : $from.' – '.$this->ends_on->translatedFormat('j M');
    }
}
