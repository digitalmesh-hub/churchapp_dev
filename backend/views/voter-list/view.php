<?php

use yii\grid\GridView;
use yii\helpers\Html;
use yii\helpers\Url;
use backend\assets\AppAsset;
use backend\components\widgets\FlashResult;
use common\models\extendedmodels\ExtendedVoterList;
use common\models\extendedmodels\ExtendedVoterListEntry;

/* @var $this yii\web\View */
/* @var $asOn DateTimeImmutable */
/* @var $list common\models\extendedmodels\ExtendedVoterList|null */
/* @var $rules array min_age, age_basis, fund */
/* @var $newCount int people the next export would add */
/* @var $excludedCount int */
/* @var $reasonCounts array reason => people */
/* @var $batches array[] batch (ExtendedVoterListBatch), serials [first, last] */
/* @var $entries yii\data\ActiveDataProvider|null */
/* @var $counts array included, withdrawn */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$dateParam = $asOn->format('Y-m-d');
$dateLabel = $asOn->format('d M Y');
$this->title = 'Voter list · ' . $dateLabel;
$newBatchId = (int) Yii::$app->request->get('new', 0);
$nextBatchNo = count($batches) + 1;
$page = (int) Yii::$app->request->get('page', 1);
$canExport = $list || $rules['fund'];

$this->registerJs(<<<'JS'
// Bootstrap 3 dialogs inside positioned containers can sit under their backdrop: keep it under <body>
$('#vl-withdraw-modal').appendTo('body');
// Withdraw: open the dialog for the clicked voter
$(document).on('click', '.vl-withdraw-open', function () {
    var $btn = $(this);
    var $modal = $('#vl-withdraw-modal');
    $modal.find('input[name=id]').val($btn.data('id'));
    $modal.find('.vl-withdraw-who').text('Serial ' + $btn.data('serial') + ' · ' + $btn.data('name'));
    $modal.find('textarea[name=reason]').val('');
    $modal.find('.vl-withdraw-error').hide();
    $modal.find('button[type=submit]').prop('disabled', false).text('Withdraw voter');
    $modal.modal('show');
});
$('#vl-withdraw-modal').on('shown.bs.modal', function () {
    $(this).find('textarea[name=reason]').trigger('focus');
});
$(document).on('submit', '#vl-withdraw-form', function (e) {
    var $reason = $(this).find('textarea[name=reason]');
    if ($.trim($reason.val()) === '') {
        e.preventDefault();
        $(this).find('.vl-withdraw-error').show();
        $reason.trigger('focus');
        return;
    }
    $(this).find('button[type=submit]').prop('disabled', true).text('Withdrawing…');
});
$(document).on('submit', '#vl-export', function () {
    $(this).find('button[type=submit]').prop('disabled', true).text('Exporting…');
});
JS
);
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Voter list · as on <?= Html::encode($dateLabel) ?></div>
<div class="col-md-12 col-sm-12 contentbg">
    <div class="Mtop10"><?= FlashResult::widget(); ?></div>
    <p class="Mtop10"><?= Html::a('← All voter lists', ['/voter-list/index']) ?></p>

    <div class="pay-card">
        <h4><?= $list && $list->title ? Html::encode($list->title) . ' · ' : '' ?>Rules</h4>
        <p style="margin:0"><?= Html::encode(ExtendedVoterList::rulesLabel($rules, $asOn)) ?></p>
        <p class="pay-muted" style="margin:6px 0 0;font-size:13px">
            <?= $list
                ? 'Fixed when this list was first exported on ' . Html::encode(date('d M Y', strtotime($list->created_at))) . '. Every batch for this date uses them.'
                : 'These rules will be saved with the list on its first export.' ?>
        </p>
    </div>

    <div class="pay-card">
        <h4><?= $list ? 'Next export: batch ' . $nextBatchNo : 'First export for this date' ?></h4>
        <?php if (!$canExport): ?>
            <div class="alert alert-warning" style="margin:0">No fund is marked "required for voting". Set one under Payments → Fund Types first.</div>
        <?php else: ?>
            <p style="margin:0 0 6px">
                <strong><?= (int) $newCount ?></strong> <?= $list ? 'new ' : '' ?>voter<?= $newCount == 1 ? '' : 's' ?> can be exported now<?= $list ? ' (people not in this list yet)' : '' ?>.
                <strong><?= (int) $excludedCount ?></strong> <?= $excludedCount == 1 ? 'person is' : 'people are' ?> not eligible.
            </p>
            <?php if ($reasonCounts): ?>
                <ul class="pay-muted" style="margin:0 0 10px;font-size:13px">
                    <?php foreach ($reasonCounts as $reason => $n): ?>
                        <li><?= Html::encode($reason) ?>: <?= (int) $n ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="<?= Url::to(['/voter-list/create-batch']) ?>" id="vl-export" class="pay-row" style="align-items:flex-end">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
                <?= Html::hiddenInput('date', $dateParam) ?>
                <?php if (!$list): ?>
                    <div>
                        <label for="vl-title">Title (optional)</label>
                        <?= Html::textInput('title', '', ['id' => 'vl-title', 'class' => 'form-control', 'maxlength' => 150, 'placeholder' => 'For example: AGM 2026']) ?>
                    </div>
                <?php endif; ?>
                <div style="flex:0 0 auto">
                    <button type="submit" class="btn btn-primary" <?= $newCount ? '' : 'disabled' ?>>
                        Export <?= (int) $newCount ?> <?= $list ? 'new ' : '' ?>voter<?= $newCount == 1 ? '' : 's' ?> as batch <?= $nextBatchNo ?>
                    </button>
                </div>
                <div style="flex:0 0 auto">
                    <?= Html::a('Download not-eligible list', ['/voter-list/download', 'date' => $dateParam, 'what' => 'excluded'], ['class' => 'btn btn-default']) ?>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($list): ?>
        <div class="pay-card">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
                <h4 style="margin:0">Batches</h4>
                <?= Html::a('Download complete list', ['/voter-list/download', 'date' => $dateParam, 'what' => 'all'], ['class' => 'btn btn-primary btn-sm']) ?>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered" style="margin:0">
                    <thead><tr><th>Batch</th><th>Exported</th><th class="text-right">Voters</th><th>Serial nos.</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($batches as $b): $batch = $b['batch']; ?>
                        <tr<?= (int) $batch->id === $newBatchId ? ' class="success"' : '' ?>>
                            <td><?= (int) $batch->batch_no ?><?= (int) $batch->id === $newBatchId ? ' <span class="label label-success">New</span>' : '' ?></td>
                            <td><?= Html::encode(date('d M Y, h:i A', strtotime($batch->generated_at))) ?></td>
                            <td class="text-right"><?= (int) $batch->voter_count ?></td>
                            <td><?= $b['serials'][0] ? (int) $b['serials'][0] . '–' . (int) $b['serials'][1] : '' ?></td>
                            <td><?= Html::a('Download', ['/voter-list/download', 'date' => $dateParam, 'what' => 'batch', 'batch' => $batch->id], ['class' => 'btn btn-default btn-sm']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="pay-muted" style="margin:8px 0 0;font-size:13px">
                <?= (int) $counts['included'] ?> voter<?= $counts['included'] == 1 ? '' : 's' ?> in this list<?= $counts['withdrawn'] ? ', ' . (int) $counts['withdrawn'] . ' withdrawn' : '' ?>.
                Each download also has a sheet of who is not eligible yet and why.
            </p>
        </div>

        <div class="pay-card">
            <h4>Voters</h4>
            <?= GridView::widget([
                'dataProvider' => $entries,
                'layout' => '{items}<div class="table-btn text-right">{pager}</div>',
                'tableOptions' => ['class' => 'table table-bordered'],
                'rowOptions' => function ($e) {
                    return $e->status === ExtendedVoterListEntry::STATUS_WITHDRAWN ? ['class' => 'text-muted', 'style' => 'background:#f6f6f6'] : [];
                },
                'columns' => [
                    ['label' => 'Serial', 'value' => function ($e) { return $e->serial_no; }],
                    ['label' => 'Name', 'value' => function ($e) { return $e->voter_name; }],
                    ['label' => 'Member / Spouse', 'value' => function ($e) { return $e->personLabel; }],
                    ['label' => 'Membership no.', 'value' => function ($e) { return $e->memberno; }],
                    ['label' => 'Zone', 'value' => function ($e) { return (string) $e->zone_name; }],
                    ['label' => 'Age on ' . $dateLabel, 'value' => function ($e) { return $e->age_on_date; }],
                    ['label' => 'Batch', 'value' => function ($e) { return $e->batch ? $e->batch->batch_no : ''; }],
                    ['label' => 'Status', 'value' => function ($e) {
                        return $e->status === ExtendedVoterListEntry::STATUS_WITHDRAWN ? 'Withdrawn: ' . $e->withdrawn_reason : 'Included';
                    }],
                    ['label' => '', 'format' => 'raw', 'contentOptions' => ['style' => 'white-space:nowrap'], 'value' => function ($e) use ($page) {
                        if ($e->status !== ExtendedVoterListEntry::STATUS_WITHDRAWN) {
                            return Html::button('Withdraw', [
                                'class' => 'btn btn-default btn-xs vl-withdraw-open',
                                'data-id' => $e->id,
                                'data-serial' => $e->serial_no,
                                'data-name' => $e->voter_name,
                            ]);
                        }
                        return Html::beginForm(['/voter-list/restore'], 'post', ['style' => 'margin:0'])
                            . Html::hiddenInput('id', $e->id)
                            . Html::hiddenInput('page', $page)
                            . Html::submitButton('Restore', ['class' => 'btn btn-default btn-xs'])
                            . Html::endForm();
                    }],
                ],
            ]) ?>
        </div>

        <div class="modal fade" id="vl-withdraw-modal" tabindex="-1" role="dialog" aria-labelledby="vl-withdraw-title">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <?= Html::beginForm(['/voter-list/withdraw'], 'post', ['id' => 'vl-withdraw-form', 'style' => 'margin:0']) ?>
                        <?= Html::hiddenInput('id', '') ?>
                        <?= Html::hiddenInput('page', $page) ?>
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="vl-withdraw-title">Withdraw voter</h4>
                        </div>
                        <div class="modal-body">
                            <p><strong class="vl-withdraw-who"></strong></p>
                            <label for="vl-withdraw-reason">Reason <span class="pay-req">*</span></label>
                            <?= Html::textarea('reason', '', ['id' => 'vl-withdraw-reason', 'class' => 'form-control', 'rows' => 3, 'maxlength' => 255, 'placeholder' => 'For example: died on 10 Dec 2026']) ?>
                            <p class="text-danger vl-withdraw-error" style="display:none;margin:6px 0 0">Enter a reason for withdrawing this voter.</p>
                            <p class="pay-muted" style="margin:10px 0 0;font-size:13px">The serial number stays with this voter and is never reused. Downloads show them struck through with this reason. You can restore them later.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Withdraw voter</button>
                        </div>
                    <?= Html::endForm() ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
