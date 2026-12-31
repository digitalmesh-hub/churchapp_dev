<?php

use yii\grid\GridView;
use yii\helpers\Html;
use yii\helpers\Url;
use kartik\date\DatePicker;
use backend\assets\AppAsset;
use common\enums\PaymentFrequency;
use common\enums\PaymentMode;
use common\models\extendedmodels\ExtendedMemberPayment;

/* @var $this yii\web\View */
/* @var $filters array current filter values */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $totals array[] fund_code, total, lines */
/* @var $funds array id => label */
/* @var $zones array id => name */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->title = 'Payment Register';
$grandTotal = array_sum(array_column($totals, 'total'));
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Payment Register</div>
<div class="col-md-12 col-sm-12 contentbg">
    <form method="get" action="<?= Url::to(['/payment/register']) ?>" class="pay-card Mtop15">
        <div class="pay-row">
            <div>
                <label for="reg-from">Paid from</label>
                <?= DatePicker::widget([
                    'name' => 'date_from', 'id' => 'reg-from', 'value' => $filters['date_from'], 'readonly' => true, 'removeButton' => false,
                    'pluginOptions' => ['autoclose' => true, 'format' => 'dd MM yyyy', 'todayHighlight' => true],
                ]) ?>
            </div>
            <div>
                <label for="reg-to">Paid to</label>
                <?= DatePicker::widget([
                    'name' => 'date_to', 'id' => 'reg-to', 'value' => $filters['date_to'], 'readonly' => true, 'removeButton' => false,
                    'pluginOptions' => ['autoclose' => true, 'format' => 'dd MM yyyy', 'todayHighlight' => true],
                ]) ?>
            </div>
            <div>
                <label for="reg-fund">Fund</label>
                <?= Html::dropDownList('fund_type_id', $filters['fund_type_id'], $funds, ['id' => 'reg-fund', 'class' => 'form-control', 'prompt' => 'All funds']) ?>
            </div>
            <div>
                <label for="reg-zone">Zone</label>
                <?= Html::dropDownList('zone_id', $filters['zone_id'], $zones, ['id' => 'reg-zone', 'class' => 'form-control', 'prompt' => 'All zones']) ?>
            </div>
            <div>
                <label for="reg-mode">Mode</label>
                <?= Html::dropDownList('payment_mode', $filters['payment_mode'], PaymentMode::options(), ['id' => 'reg-mode', 'class' => 'form-control', 'prompt' => 'All modes']) ?>
            </div>
        </div>
        <div class="text-right">
            <button type="submit" class="btn btn-primary">Show</button>
            <a class="btn btn-default" href="<?= Url::to(array_merge(['/payment/register-export'], $filters)) ?>">Download Excel</a>
        </div>
    </form>

    <div class="pay-card">
        <h4>Totals for <?= Html::encode($filters['date_from']) ?> – <?= Html::encode($filters['date_to']) ?></h4>
        <?php if (!$totals): ?>
            <p class="pay-muted">No payments in this period.</p>
        <?php else: ?>
            <table class="table table-bordered pay-totals" style="max-width:480px">
                <thead><tr><th>Fund</th><th class="text-right">Lines</th><th class="text-right">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($totals as $t): ?>
                    <tr><td><?= Html::encode($t['fund_code']) ?></td><td class="text-right"><?= (int) $t['lines'] ?></td><td class="text-right">₹<?= Yii::$app->formatter->asDecimal($t['total'], 2) ?></td></tr>
                <?php endforeach; ?>
                <tr><th>Total</th><th></th><th class="text-right">₹<?= Yii::$app->formatter->asDecimal($grandTotal, 2) ?></th></tr>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="pay-card">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'layout' => '{items}<div class="table-btn text-right">{pager}</div>',
            'tableOptions' => ['class' => 'table table-bordered'],
            'emptyText' => 'No payments in this period.',
            'columns' => [
                ['label' => 'Paid on', 'value' => function ($row) { return date('d M Y', strtotime($row['payment_date'])); }],
                ['label' => 'Receipt', 'value' => function ($row) { return $row['receipt_no'] !== null && $row['receipt_no'] !== '' ? $row['receipt_no'] : '—'; }],
                ['label' => 'Membership no.', 'attribute' => 'memberno'],
                ['label' => 'Member', 'attribute' => 'member_name'],
                ['label' => 'Zone', 'value' => function ($row) { return (string) $row['zone']; }],
                ['label' => 'Fund', 'attribute' => 'fund_code'],
                ['label' => 'Period', 'value' => function ($row) { return ExtendedMemberPayment::periodLabel($row['period_from'], $row['period_to']); }],
                ['label' => 'Frequency', 'value' => function ($row) { $f = PaymentFrequency::tryFrom($row['frequency']); return $f ? $f->label() : $row['frequency']; }],
                ['label' => 'Amount', 'contentOptions' => ['class' => 'text-right'], 'headerOptions' => ['class' => 'text-right'],
                    'value' => function ($row) { return '₹' . Yii::$app->formatter->asDecimal($row['amount'], 2); }],
                ['label' => 'Mode', 'value' => function ($row) { $m = PaymentMode::tryFrom($row['payment_mode']); return $m ? $m->label() : $row['payment_mode']; }],
                ['label' => 'Reference', 'value' => function ($row) { return (string) $row['reference_no']; }],
            ],
        ]) ?>
    </div>
</div>
