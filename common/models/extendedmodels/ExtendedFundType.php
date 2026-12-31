<?php

namespace common\models\extendedmodels;

use Yii;
use common\enums\PaymentFrequency;
use common\models\basemodels\FundType;

/**
 * Funds a church collects (MS, MF, CMF, Cemetery maintenance fund, ...), one set per institution.
 */
class ExtendedFundType extends FundType
{
    /** Seeded for every church the first time its payment screens are opened. */
    const DEFAULTS = [
        ['code' => 'MS', 'name' => 'Monthly subscription', 'default_frequency' => 'monthly', 'required_for_voting' => 1, 'sort_order' => 1],
        ['code' => 'MF', 'name' => 'MF', 'default_frequency' => 'monthly', 'required_for_voting' => 0, 'sort_order' => 2],
        ['code' => 'CMF', 'name' => 'CMF', 'default_frequency' => 'monthly', 'required_for_voting' => 0, 'sort_order' => 3],
        ['code' => 'CEM', 'name' => 'Cemetery maintenance fund', 'default_frequency' => 'financial_year', 'required_for_voting' => 0, 'sort_order' => 4],
    ];

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return array_merge([
            [['code', 'name'], 'trim'],
            [['code'], 'filter', 'filter' => 'strtoupper'],
            [['code'], 'match', 'pattern' => '/^[A-Z0-9_]+$/', 'message' => 'Code may contain only letters, numbers and underscores.'],
            [['default_frequency'], 'default', 'value' => null],
            [['default_frequency'], 'in', 'range' => array_column(PaymentFrequency::cases(), 'value')],
            [['monthly_rate'], 'default', 'value' => null],
            [['monthly_rate'], 'number', 'min' => 0, 'max' => 9999999],
            [['required_for_voting', 'active'], 'boolean'],
            [['sort_order'], 'default', 'value' => 0],
            [['sort_order'], 'integer', 'min' => 0, 'max' => 9999],
        ], parent::rules());
    }

    /**
     * Fields the fund form may set. The institution, the audit columns and active are set by the code,
     * never from the post.
     */
    public function safeAttributes()
    {
        return ['code', 'name', 'default_frequency', 'monthly_rate', 'sort_order', 'required_for_voting'];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return array_merge(parent::attributeLabels(), [
            'default_frequency' => 'Default frequency',
            'monthly_rate' => 'Monthly rate (₹)',
            'required_for_voting' => 'Required for voting',
            'sort_order' => 'Sort order',
        ]);
    }

    /**
     * Creates the default funds for a church that has none yet.
     */
    public static function ensureDefaults(int $institutionId, ?int $userId = null): void
    {
        if (static::find()->where(['institutionid' => $institutionId])->exists()) {
            return;
        }
        foreach (self::DEFAULTS as $row) {
            $fund = new static($row);
            $fund->institutionid = $institutionId;
            $fund->active = 1;
            $fund->created_by = $userId;
            try {
                $fund->save(false);
            } catch (\yii\db\IntegrityException $e) {
                // Another request seeded the same code at the same moment; nothing to do.
            }
        }
    }

    /**
     * Funds of one church in display order.
     *
     * @return static[]
     */
    public static function forInstitution(int $institutionId, bool $activeOnly = true): array
    {
        $query = static::find()->where(['institutionid' => $institutionId]);
        if ($activeOnly) {
            $query->andWhere(['active' => 1]);
        }
        return $query->orderBy(['sort_order' => SORT_ASC, 'code' => SORT_ASC])->all();
    }

    /** Short label for dropdowns, e.g. "MS · Monthly subscription" or just "MF". */
    public function getLabel(): string
    {
        return strcasecmp($this->code, $this->name) === 0 ? $this->code : $this->code . ' · ' . $this->name;
    }

    /** Frequency label, or an empty string when no default is set. */
    public function getDefaultFrequencyLabel(): string
    {
        $frequency = $this->default_frequency ? PaymentFrequency::tryFrom($this->default_frequency) : null;
        return $frequency ? $frequency->label() : '';
    }
}
