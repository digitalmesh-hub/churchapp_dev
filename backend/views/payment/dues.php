<?php

use yii\grid\GridView;
use yii\helpers\Html;
use yii\helpers\Url;
use backend\assets\AppAsset;

/* @var $this yii\web\View */
/* @var $filters array current filter values */
/* @var $fund common\models\extendedmodels\ExtendedFundType|null */
/* @var $notice string */
/* @var $dataProvider yii\data\ArrayDataProvider */
/* @var $summary array families, months, amount (null when the fund has no rate) */
/* @var $funds array id => label */
/* @var $zones array id => name */
/* @var $years int[] */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->title = 'Dues Report';
$monthNames = [];
foreach (range(1, 12) as $m) {
    $monthNames[$m] = date('M', mktime(0, 0, 0, $m, 1));
}
$yearOptions = array_combine($years, $years);
$fundCode = $fund ? $fund->code : '';
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Dues Report</div>
<div class="col-md-12 col-sm-12 contentbg">
    <form method="get" action="<?= Url::to(['/payment/dues']) ?>" class="pay-card Mtop15">
        <div class="pay-row">
            <div>
                <label for="dues-fund">Fund <span class="pay-req">*</span></label>
                <?= Html::dropDownList('fund_type_id', $filters['fund_type_id'], $funds, ['id' => 'dues-fund', 'class' => 'form-control', 'required' => true]) ?>
            </div>
            <div>
                <label for="dues-from-m">From month <span class="pay-req">*</span></label>
                <div class="pay-per">
                    <?= Html::dropDownList('from_month', $filters['from_month'], $monthNames, ['id' => 'dues-from-m', 'class' => 'form-control', 'aria-label' => 'From month']) ?>
                    <?= Html::dropDownList('from_year', $filters['from_year'], $yearOptions, ['id' => 'dues-from-y', 'class' => 'form-control', 'aria-label' => 'From year']) ?>
                </div>
            </div>
            <div>
                <label for="dues-to-m">To month <span class="pay-req">*</span></label>
                <div class="pay-per">
                    <?= Html::dropDownList('to_month', $filters['to_month'], $monthNames, ['id' => 'dues-to-m', 'class' => 'form-control', 'aria-label' => 'To month']) ?>
                    <?= Html::dropDownList('to_year', $filters['to_year'], $yearOptions, ['id' => 'dues-to-y', 'class' => 'form-control', 'aria-label' => 'To year']) ?>
                </div>
            </div>
            <div>
                <label for="dues-zone">Zone</label>
                <?= Html::dropDownList('zone_id', $filters['zone_id'], $zones, ['id' => 'dues-zone', 'class' => 'form-control', 'prompt' => 'All zones']) ?>
            </div>
        </div>
        <div class="text-right">
            <button type="submit" class="btn btn-primary">Show</button>
            <?php if ($fund): ?>
                <a class="btn btn-default" href="<?= Url::to(array_merge(['/payment/dues-export'], $filters)) ?>">Download Excel</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-info"><?= Html::encode($notice) ?></div>
    <?php endif; ?>

    <?php if (!$fund): ?>
        <div class="pay-card"><p class="pay-muted">Choose a fund to see its dues.</p></div>
    <?php else: ?>
        <div class="pay-card">
            <h4><?= Html::encode($fundCode) ?> dues · <?= Html::encode($monthNames[$filters['from_month']] . ' ' . $filters['from_year']) ?> – <?= Html::encode($monthNames[$filters['to_month']] . ' ' . $filters['to_year']) ?></h4>
            <p class="pay-muted" style="margin:0">
                <?= (int) $summary['families'] ?> famil<?= $summary['families'] == 1 ? 'y' : 'ies' ?> with unpaid months ·
                <?= (int) $summary['months'] ?> unpaid month<?= $summary['months'] == 1 ? '' : 's' ?>
                <?php if ($summary['amount'] !== null): ?>
                    · ₹<?= Yii::$app->formatter->asDecimal($summary['amount'], 2) ?> due at the fund's monthly rate
                <?php endif; ?>
            </p>
            <p class="pay-muted" style="margin:6px 0 0;font-size:13px">A month counts as paid when a payment for this fund covers it. Families who joined during the period owe only from their joining month (Member Since). Families where both member and spouse are inactive are left out.</p>
        </div>

        <div class="pay-card">
            <?= GridView::widget([
                'dataProvider' => $dataProvider,
                'layout' => '{items}<div class="table-btn text-right">{pager}</div>',
                'tableOptions' => ['class' => 'table table-bordered'],
                'emptyText' => 'Every family has paid ' . Html::encode($fundCode) . ' for this period.',
                'emptyTextOptions' => ['class' => 'pay-muted'],
                'columns' => [
                    ['label' => 'Zone', 'value' => function ($row) { return $row['zone'] !== '' ? $row['zone'] : '—'; }],
                    ['label' => 'Membership no.', 'format' => 'raw', 'value' => function ($row) {
                        $canRecord = Yii::$app->user->can(\backend\controllers\PaymentController::PRIV_MANAGE_PAYMENTS);
                        return $canRecord ? Html::a(Html::encode($row['memberno']), ['/payment/member', 'id' => $row['memberid']]) : Html::encode($row['memberno']);
                    }],
                    ['label' => 'Head of family', 'value' => function ($row) { return $row['hof_name']; }],
                    ['label' => 'Family', 'value' => function ($row) { return $row['family_name']; }],
                    ['label' => 'Phone', 'value' => function ($row) { return $row['phone'] !== '' ? $row['phone'] : '—'; }],
                    ['label' => $fundCode . ' paid up to', 'value' => function ($row) { return $row['paid_up_to'] ? date('M Y', strtotime($row['paid_up_to'])) : 'Never paid'; }],
                    ['label' => 'Unpaid months', 'contentOptions' => ['class' => 'text-right'], 'headerOptions' => ['class' => 'text-right'], 'value' => function ($row) { return $row['unpaid_count']; }],
                    ['label' => 'Unpaid periods', 'value' => function ($row) { return $row['unpaid_label']; }],
                    ['label' => 'Amount due', 'visible' => $summary['amount'] !== null, 'contentOptions' => ['class' => 'text-right'], 'headerOptions' => ['class' => 'text-right'],
                        'value' => function ($row) { return $row['amount_due'] !== null ? '₹' . Yii::$app->formatter->asDecimal($row['amount_due'], 2) : ''; }],
                ],
            ]) ?>
        </div>
    <?php endif; ?>
</div>
