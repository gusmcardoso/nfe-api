<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alíquotas como texto ("18.0000"): float perderia precisão.
 *
 * @property string $icms_aliquota
 * @property string $pis_aliquota
 * @property string $cofins_aliquota
 * @property string|null $ibs_uf_aliquota
 * @property string|null $ibs_municipio_aliquota
 * @property string|null $cbs_aliquota
 */
#[Fillable([
    'regra_tributaria_id', 'valida_desde', 'cfop_interno', 'cfop_interestadual', 'icms_cst', 'icms_csosn',
    'icms_aliquota', 'pis_cst', 'pis_aliquota', 'cofins_cst', 'cofins_aliquota', 'ibscbs_cst',
    'ibscbs_cclasstrib', 'ibs_uf_aliquota', 'ibs_municipio_aliquota', 'cbs_aliquota', 'conferida_pelo_contador',
])]
class RegraVigencia extends Model
{
    protected $table = 'regra_vigencias';

    /** @return BelongsTo<RegraTributaria, $this> */
    public function regra(): BelongsTo
    {
        return $this->belongsTo(RegraTributaria::class, 'regra_tributaria_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'valida_desde' => 'immutable_date',
            'icms_aliquota' => 'decimal:4',
            'pis_aliquota' => 'decimal:4',
            'cofins_aliquota' => 'decimal:4',
            'ibs_uf_aliquota' => 'decimal:4',
            'ibs_municipio_aliquota' => 'decimal:4',
            'cbs_aliquota' => 'decimal:4',
            'conferida_pelo_contador' => 'boolean',
        ];
    }
}
