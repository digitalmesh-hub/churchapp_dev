<?php

use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;
use kartik\date\DatePicker;
use backend\assets\AppAsset;
use backend\components\widgets\FlashResult;
use common\enums\PaymentFrequency;
use common\enums\PaymentMode;
use common\models\extendedmodels\ExtendedMemberPayment;

/* @var $this yii\web\View */
/* @var $member common\models\extendedmodels\ExtendedMember */
/* @var $funds common\models\extendedmodels\ExtendedFundType[] active funds */
/* @var $paidUpTo array fund id => Y-m-d */
/* @var $paidPeriods array[] */
/* @var $history array[] */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->registerJsFile($assetName->baseUrl . '/theme/js/Remember.payment.ui.js', ['depends' => [AppAsset::className()]]);
$this->title = 'Member Payments';

$memberName = trim(implode(' ', array_filter([$member->firstName, $member->middleName, $member->lastName])));
$spouseName = trim(implode(' ', array_filter([$member->spouse_firstName, $member->spouse_middleName, $member->spouse_lastName])));
$familyName = $memberName . ($spouseName !== '' ? ' & ' . $spouseName : '');

$currentYear = (int) date('Y');
$config = [
    'memberid' => (int) $member->memberid,
    'saveUrl' => Url::to(['/payment/save-payment']),
    'maxLines' => ExtendedMemberPayment::MAX_LINES,
    'defaultYear' => $currentYear,
    'defaultMonth' => (int) date('n'),
    'years' => range($currentYear - 6, $currentYear + 1),
    'funds' => array_map(function ($f) {
        return [
            'id' => (int) $f->id,
            'code' => $f->code,
            'label' => $f->label,
            'rate' => $f->monthly_rate !== null ? (float) $f->monthly_rate : null,
            'freq' => $f->default_frequency ?: PaymentFrequency::MONTHLY->value,
            'voting' => (int) $f->required_for_voting,
        ];
    }, $funds),
    'freqs' => array_map(function (PaymentFrequency $f) {
        return ['v' => $f->value, 't' => $f->label(), 'm' => $f->months(), 'fixed' => $f->fixedStartMonth()];
    }, PaymentFrequency::cases()),
    'paid' => array_map(function ($p) {
        return ['fund' => (int) $p['fund_type_id'], 'from' => $p['period_from'], 'to' => $p['period_to'], 'receipt' => $p['receipt_no']];
    }, $paidPeriods),
];
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Member Payments</div>
<div class="col-md-12 col-sm-12 contentbg">
    <div class="Mtop10"><?= FlashResult::widget(); ?></div>

    <div class="pay-card Mtop10">
        <div class="pay-head">
            <h4>Member payments</h4>
            <a href="<?= Url::to(['/payment/index']) ?>">&larr; Change member</a>
        </div>
        <div class="pay-mem">
            <div class="pay-who">
                <?= Html::encode($familyName) ?>
                <small>
                    <?= Html::encode($member->memberno) ?>
                    · Head of family: <?= $member->head_of_family === 's' ? 'spouse' : 'member' ?>
                    <?= $member->zone ? ' · ' . Html::encode($member->zone->description) : '' ?>
                </small>
            </div>
            <div class="pay-chips">
                <?php foreach ($funds as $fund): ?>
                    <?php $upTo = $paidUpTo[(int) $fund->id] ?? null; ?>
                    <div class="pay-chip<?= $upTo ? '' : ' pay-none' ?>">
                        <?= Html::encode($fund->code) ?> paid up to
                        <b><?= $upTo ? date('M Y', strtotime($upTo)) : 'Not paid' ?></b>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if (!$funds): ?>
        <div class="alert alert-warning">No active funds are set up. Add funds under Payments &rarr; Fund Types first.</div>
    <?php else: ?>
    <form class="pay-card" id="pay-form" novalidate data-config="<?= Html::encode(Json::encode($config)) ?>">
        <h4>Record payment <small class="pay-muted" style="font-size:12px;margin-left:8px"><span class="pay-req">*</span> Required</small></h4>
        <div class="pay-row">
            <div>
                <label for="pay-rno">Receipt no. (optional)</label>
                <input type="text" id="pay-rno" class="form-control" maxlength="50" placeholder="Optional">
            </div>
            <div>
                <label for="pay-date">Payment date <span class="pay-req">*</span></label>
                <?= DatePicker::widget([
                    'name' => 'payment_date',
                    'id' => 'pay-date',
                    'value' => date('d F Y'),
                    'readonly' => true,
                    'removeButton' => false,
                    'pluginOptions' => ['autoclose' => true, 'format' => 'dd MM yyyy', 'endDate' => '0d', 'todayHighlight' => true],
                ]) ?>
            </div>
            <div>
                <label for="pay-mode">Mode <span class="pay-req">*</span></label>
                <?= Html::dropDownList('payment_mode', PaymentMode::CASH->value, PaymentMode::options(), ['id' => 'pay-mode', 'class' => 'form-control']) ?>
            </div>
            <div>
                <label for="pay-ref">Cheque / UPI / bank ref.</label>
                <input type="text" id="pay-ref" class="form-control" maxlength="100" placeholder="Optional">
            </div>
        </div>

        <div id="pay-lines"></div>

        <div class="pay-acts">
            <button type="button" class="btn btn-default" id="pay-add">+ Add another fund</button>
            <div class="pay-total">Total <b id="pay-total">₹0</b></div>
        </div>
        <div class="Mtop10">
            <label for="pay-rem">Remarks</label>
            <input type="text" id="pay-rem" class="form-control" maxlength="255" placeholder="Optional">
        </div>
        <div class="pay-acts">
            <span class="pay-hint">Pick the start month; the period runs on from there and can cross into the next year (e.g. Dec 2026 – Feb 2027). Financial year = April to March.</span>
            <button type="submit" class="btn btn-primary" id="pay-save">Save payment</button>
        </div>
        <div id="pay-msg" class="pay-msg Mtop10" role="alert"></div>
    </form>
    <?php endif; ?>

    <div class="pay-card">
        <h4>Payment history</h4>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr><th>Receipt</th><th>Paid on</th><th>Fund</th><th>Period</th><th>Frequency</th><th class="text-right">Amount</th><th>Mode</th><th>Reference</th><th>Remarks</th></tr>
                </thead>
                <tbody>
                <?php if (!$history): ?>
                    <tr><td colspan="9" class="text-center pay-muted">No payments recorded yet for this family.</td></tr>
                <?php endif; ?>
                <?php foreach ($history as $row): ?>
                    <?php
                    $frequency = PaymentFrequency::tryFrom($row['frequency']);
                    $mode = PaymentMode::tryFrom($row['payment_mode']);
                    ?>
                    <tr>
                        <td><?= $row['receipt_no'] !== null && $row['receipt_no'] !== '' ? Html::encode($row['receipt_no']) : '—' ?></td>
                        <td><?= date('d M Y', strtotime($row['payment_date'])) ?></td>
                        <td><span class="pay-tag"><?= Html::encode($row['fund_code']) ?></span></td>
                        <td><?= Html::encode(ExtendedMemberPayment::periodLabel($row['period_from'], $row['period_to'])) ?></td>
                        <td><?= Html::encode($frequency ? $frequency->label() : $row['frequency']) ?></td>
                        <td class="text-right">₹<?= Yii::$app->formatter->asDecimal($row['amount'], 2) ?></td>
                        <td><?= Html::encode($mode ? $mode->label() : $row['payment_mode']) ?></td>
                        <td><?= Html::encode((string) $row['reference_no']) ?></td>
                        <td><?= Html::encode((string) $row['remarks']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
