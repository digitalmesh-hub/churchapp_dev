<?php

namespace backend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use yii\data\ArrayDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use common\enums\PaymentFrequency;
use common\enums\PaymentMode;
use common\models\extendedmodels\ExtendedFundType;
use common\models\extendedmodels\ExtendedMemberPayment;
use common\models\extendedmodels\ExtendedMemberPaymentItem;
use common\models\extendedmodels\ExtendedZone;

/**
 * Payments module: member payments (search, then a family's payments), payment register, fund setup.
 */
class PaymentController extends BaseController
{
    /** Search members, view their payments and record new ones. */
    const PRIV_MANAGE_PAYMENTS = 'd4955ad5-d7aa-435f-9234-607ea83b66fb';
    /** Payment register and dues report. */
    const PRIV_PAYMENT_REPORTS = '64e842dd-1997-409c-b54d-17b786a5f8bb';
    /** Add, edit and activate/deactivate funds. */
    const PRIV_MANAGE_FUNDS = '6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5';

    /** Privilege required per action. */
    const ACTION_PRIVILEGES = [
        'index' => self::PRIV_MANAGE_PAYMENTS,
        'search-members' => self::PRIV_MANAGE_PAYMENTS,
        'member' => self::PRIV_MANAGE_PAYMENTS,
        'save-payment' => self::PRIV_MANAGE_PAYMENTS,
        'register' => self::PRIV_PAYMENT_REPORTS,
        'register-export' => self::PRIV_PAYMENT_REPORTS,
        'dues' => self::PRIV_PAYMENT_REPORTS,
        'dues-export' => self::PRIV_PAYMENT_REPORTS,
        'fund-types' => self::PRIV_MANAGE_FUNDS,
        'fund-type-save' => self::PRIV_MANAGE_FUNDS,
        'fund-type-toggle' => self::PRIV_MANAGE_FUNDS,
    ];

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'rules' => [['allow' => true, 'roles' => ['@']]],
            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'save-payment' => ['POST'],
                    'fund-type-save' => ['POST'],
                    'fund-type-toggle' => ['POST'],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        // parent runs the access filter first, which sends guests to the login page
        if (!parent::beforeAction($action)) {
            return false;
        }
        $privilege = self::ACTION_PRIVILEGES[$action->id] ?? null;
        if ($privilege === null || !Yii::$app->user->can($privilege)) {
            throw new ForbiddenHttpException('You are not allowed to perform the requested action');
        }
        return true;
    }

    private function institutionId(): int
    {
        return (int) $this->currentUser()->institutionid;
    }

    // ------------------------------------------------------------------ member payments

    /** Page 1: member search. */
    public function actionIndex()
    {
        return $this->render('index');
    }

    /** Ajax: families matching the search term. */
    public function actionSearchMembers($term = '')
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        return [
            'status' => 'success',
            'list' => ExtendedMemberPayment::searchMembers($this->institutionId(), (string) $term),
        ];
    }

    /** Page 2: a family's paid-up-to summary, the payment form and history. */
    public function actionMember($id)
    {
        $institutionId = $this->institutionId();
        $member = ExtendedMemberPayment::findFamily($institutionId, (int) $id);
        if (!$member) {
            throw new NotFoundHttpException('Member not found.');
        }
        ExtendedFundType::ensureDefaults($institutionId, $this->currentUserId());

        return $this->render('member', [
            'member' => $member,
            'funds' => ExtendedFundType::forInstitution($institutionId),
            'paidUpTo' => ExtendedMemberPaymentItem::paidUpTo($institutionId, (int) $member->memberid),
            'paidPeriods' => ExtendedMemberPaymentItem::paidPeriods($institutionId, (int) $member->memberid),
            'history' => ExtendedMemberPayment::history($institutionId, (int) $member->memberid),
        ]);
    }

    /** Ajax: saves one receipt. On success the page reloads and shows a flash message. */
    public function actionSavePayment()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $post = Yii::$app->request->post();
        $memberId = (int) ($post['memberid'] ?? 0);

        $result = ExtendedMemberPayment::record($this->institutionId(), $memberId, $this->currentUserId(), [
            'payment_date' => $post['payment_date'] ?? '',
            'payment_mode' => $post['payment_mode'] ?? '',
            'receipt_no' => $post['receipt_no'] ?? '',
            'reference_no' => $post['reference_no'] ?? '',
            'remarks' => $post['remarks'] ?? '',
            'lines' => $post['lines'] ?? [],
        ]);

        if (!$result['success']) {
            return ['status' => 'error', 'errors' => $result['errors']];
        }
        $payment = $result['payment'];
        // FlashResult loops over the flash (needs an array) and prints it raw, so encode user input
        $this->sessionAddFlashArray('success', ($payment->receipt_no ? 'Saved receipt ' . Html::encode($payment->receipt_no) : 'Saved payment')
            . ' · ₹' . Yii::$app->formatter->asDecimal($payment->total_amount, 2) . '.');
        return ['status' => 'success'];
    }

    // ------------------------------------------------------------------ payment register

    /** Payment register: one row per fund line, filtered by payment date, fund, zone and mode. */
    public function actionRegister()
    {
        $institutionId = $this->institutionId();
        ExtendedFundType::ensureDefaults($institutionId, $this->currentUserId());
        $filters = $this->registerFilters();
        $query = ExtendedMemberPayment::registerQuery($institutionId, $filters['sql']);

        $totals = (clone $query)
            ->select(['fund_code' => 'f.code', 'total' => 'SUM(i.amount)', 'lines' => 'COUNT(*)'])
            ->groupBy(['f.id', 'f.code', 'f.sort_order'])
            ->orderBy(['f.sort_order' => SORT_ASC])
            ->all();

        return $this->render('register', [
            'filters' => $filters['form'],
            'dataProvider' => new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 50], 'sort' => false]),
            'totals' => $totals,
            'funds' => ArrayHelper::map(ExtendedFundType::forInstitution($institutionId, false), 'id', 'label'),
            'zones' => ArrayHelper::map(ExtendedZone::find()->where(['institutionid' => $institutionId, 'active' => 1])->orderBy('description')->all(), 'zoneid', 'description'),
        ]);
    }

    /** Payment register as an Excel file, same filters as the screen. */
    public function actionRegisterExport()
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $filters = $this->registerFilters();
        $rows = ExtendedMemberPayment::registerQuery($this->institutionId(), $filters['sql'])->all();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Payment register');
        $headers = ['Payment date', 'Receipt no.', 'Membership no.', 'Member', 'Zone', 'Fund', 'Frequency', 'Period from', 'Period to', 'Amount', 'Mode', 'Reference', 'Remarks'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);

        // Text typed by people goes in as plain strings: setCellValue() would turn "=..." into a formula
        $r = 2;
        $total = 0;
        foreach ($rows as $row) {
            $frequency = PaymentFrequency::tryFrom($row['frequency']);
            $mode = PaymentMode::tryFrom($row['payment_mode']);
            $sheet->setCellValue('A' . $r, Date::PHPToExcel(strtotime($row['payment_date'])))
                ->setCellValueExplicit('B' . $r, (string) $row['receipt_no'], DataType::TYPE_STRING)
                ->setCellValueExplicit('C' . $r, (string) $row['memberno'], DataType::TYPE_STRING)
                ->setCellValueExplicit('D' . $r, (string) $row['member_name'], DataType::TYPE_STRING)
                ->setCellValueExplicit('E' . $r, (string) $row['zone'], DataType::TYPE_STRING)
                ->setCellValue('F' . $r, $row['fund_code'])
                ->setCellValue('G' . $r, $frequency ? $frequency->label() : $row['frequency'])
                ->setCellValue('H' . $r, Date::PHPToExcel(strtotime($row['period_from'])))
                ->setCellValue('I' . $r, Date::PHPToExcel(strtotime($row['period_to'])))
                ->setCellValue('J' . $r, (float) $row['amount'])
                ->setCellValue('K' . $r, $mode ? $mode->label() : $row['payment_mode'])
                ->setCellValueExplicit('L' . $r, (string) $row['reference_no'], DataType::TYPE_STRING)
                ->setCellValueExplicit('M' . $r, (string) $row['remarks'], DataType::TYPE_STRING);
            $total += (float) $row['amount'];
            $r++;
        }
        if ($r > 2) {
            foreach (['A', 'H', 'I'] as $col) {
                $sheet->getStyle($col . '2:' . $col . ($r - 1))->getNumberFormat()->setFormatCode('DD-MMM-YYYY');
            }
        }
        $sheet->setCellValue('I' . $r, 'Total')->setCellValue('J' . $r, $total);
        $sheet->getStyle('I' . $r . ':J' . $r)->getFont()->setBold(true);
        $sheet->getStyle('J2:J' . $r)->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        $filePath = tempnam(sys_get_temp_dir(), 'payreg');
        (new Xlsx($spreadsheet))->save($filePath);
        $fileName = 'payment_register_' . $filters['sql']['date_from'] . '_to_' . $filters['sql']['date_to'] . '.xlsx';
        return Yii::$app->response->sendFile($filePath, $fileName)->on(Response::EVENT_AFTER_SEND, function () use ($filePath) {
            @unlink($filePath);
        });
    }

    /**
     * Reads register filters from the query string. Defaults to the current month.
     *
     * @return array ['form' => values for the filter form, 'sql' => values for registerQuery]
     */
    private function registerFilters(): array
    {
        $request = Yii::$app->request;
        $from = ExtendedMemberPayment::parseDate((string) $request->get('date_from', '')) ?? new \DateTimeImmutable('first day of this month');
        $to = ExtendedMemberPayment::parseDate((string) $request->get('date_to', '')) ?? new \DateTimeImmutable('today');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $fundTypeId = (int) $request->get('fund_type_id', 0);
        $zoneId = (int) $request->get('zone_id', 0);
        $mode = PaymentMode::tryFrom((string) $request->get('payment_mode', ''));

        return [
            'form' => [
                'date_from' => $from->format('d F Y'),
                'date_to' => $to->format('d F Y'),
                'fund_type_id' => $fundTypeId ?: '',
                'zone_id' => $zoneId ?: '',
                'payment_mode' => $mode ? $mode->value : '',
            ],
            'sql' => [
                'date_from' => $from->format('Y-m-d'),
                'date_to' => $to->format('Y-m-d'),
                'fund_type_id' => $fundTypeId ?: null,
                'zone_id' => $zoneId ?: null,
                'payment_mode' => $mode ? $mode->value : null,
            ],
        ];
    }

    // ------------------------------------------------------------------ dues report

    /** Families with unpaid months for one fund in a month range. */
    public function actionDues()
    {
        $institutionId = $this->institutionId();
        ExtendedFundType::ensureDefaults($institutionId, $this->currentUserId());
        $filters = $this->duesFilters($institutionId);
        $rows = $filters['fund']
            ? ExtendedMemberPayment::duesReport($institutionId, $filters['fund'], $filters['from'], $filters['to'], $filters['zone_id'])
            : [];

        return $this->render('dues', [
            'filters' => $filters['form'],
            'fund' => $filters['fund'],
            'notice' => $filters['notice'],
            'dataProvider' => new ArrayDataProvider(['allModels' => $rows, 'pagination' => ['pageSize' => 100], 'sort' => false]),
            'summary' => [
                'families' => count($rows),
                'months' => array_sum(array_column($rows, 'unpaid_count')),
                'amount' => $filters['fund'] && $filters['fund']->monthly_rate !== null ? array_sum(array_column($rows, 'amount_due')) : null,
            ],
            'funds' => ArrayHelper::map(ExtendedFundType::forInstitution($institutionId, false), 'id', 'label'),
            'zones' => ArrayHelper::map(ExtendedZone::find()->where(['institutionid' => $institutionId, 'active' => 1])->orderBy('description')->all(), 'zoneid', 'description'),
            'years' => range((int) date('Y') - 6, (int) date('Y') + 1),
        ]);
    }

    /** Dues report as an Excel file, same filters as the screen. */
    public function actionDuesExport()
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $institutionId = $this->institutionId();
        $filters = $this->duesFilters($institutionId);
        $fund = $filters['fund'];
        if (!$fund) {
            throw new NotFoundHttpException('Fund not found.');
        }
        $rows = ExtendedMemberPayment::duesReport($institutionId, $fund, $filters['from'], $filters['to'], $filters['zone_id']);
        $range = ExtendedMemberPayment::periodLabel($filters['from']->format('Y-m-d'), $filters['to']->format('Y-m-d'));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Dues');
        $sheet->setCellValue('A1', $fund->code . ' dues · ' . $range);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $headers = ['Zone', 'Membership no.', 'Head of family', 'Family', 'Phone', $fund->code . ' paid up to', 'Unpaid months', 'Unpaid periods', 'Amount due'];
        $sheet->fromArray($headers, null, 'A3');
        $sheet->getStyle('A3:I3')->getFont()->setBold(true);

        $r = 4;
        foreach ($rows as $row) {
            $sheet->setCellValueExplicit('A' . $r, (string) $row['zone'], DataType::TYPE_STRING)
                ->setCellValueExplicit('B' . $r, (string) $row['memberno'], DataType::TYPE_STRING)
                ->setCellValueExplicit('C' . $r, (string) $row['hof_name'], DataType::TYPE_STRING)
                ->setCellValueExplicit('D' . $r, (string) $row['family_name'], DataType::TYPE_STRING)
                ->setCellValueExplicit('E' . $r, $row['phone'], DataType::TYPE_STRING)
                ->setCellValue('G' . $r, $row['unpaid_count'])
                ->setCellValue('H' . $r, $row['unpaid_label']);
            if ($row['paid_up_to']) {
                $sheet->setCellValue('F' . $r, Date::PHPToExcel(strtotime($row['paid_up_to'])));
                $sheet->getStyle('F' . $r)->getNumberFormat()->setFormatCode('MMM YYYY');
            } else {
                $sheet->setCellValue('F' . $r, 'Never paid');
            }
            if ($row['amount_due'] !== null) {
                $sheet->setCellValue('I' . $r, $row['amount_due']);
            }
            $r++;
        }
        $sheet->setCellValue('F' . $r, 'Total')
            ->setCellValue('G' . $r, array_sum(array_column($rows, 'unpaid_count')));
        if ($fund->monthly_rate !== null) {
            $sheet->setCellValue('I' . $r, array_sum(array_column($rows, 'amount_due')));
        }
        $sheet->getStyle('F' . $r . ':I' . $r)->getFont()->setBold(true);
        $sheet->getStyle('I4:I' . $r)->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->freezePane('A4');
        $sheet->setAutoFilter('A3:I' . max(3, $r - 1));

        $filePath = tempnam(sys_get_temp_dir(), 'paydues');
        (new Xlsx($spreadsheet))->save($filePath);
        $fileName = strtolower($fund->code) . '_dues_' . $filters['from']->format('Y-m') . '_to_' . $filters['to']->format('Y-m') . '.xlsx';
        return Yii::$app->response->sendFile($filePath, $fileName)->on(Response::EVENT_AFTER_SEND, function () use ($filePath) {
            @unlink($filePath);
        });
    }

    /**
     * Reads dues filters. Defaults: the voting fund (MS), from the start of the current
     * financial year to the current month.
     *
     * @return array fund (ExtendedFundType|null), from/to (first day of month), zone_id, form values, notice
     */
    private function duesFilters(int $institutionId): array
    {
        $request = Yii::$app->request;
        $funds = ExtendedFundType::forInstitution($institutionId, false);
        $fundId = (int) $request->get('fund_type_id', 0);
        $fund = null;
        foreach ($funds as $f) {
            if ($fundId ? (int) $f->id === $fundId : ($f->required_for_voting && $f->active)) {
                $fund = $f;
                break;
            }
        }
        if (!$fund && !$fundId && $funds) {
            $fund = $funds[0];
        }

        $now = new \DateTimeImmutable('first day of this month');
        $fyYear = (int) $now->format('n') >= PaymentFrequency::FY_START_MONTH ? (int) $now->format('Y') : (int) $now->format('Y') - 1;
        $from = $this->monthFromRequest('from', $now->setDate($fyYear, PaymentFrequency::FY_START_MONTH, 1));
        $to = $this->monthFromRequest('to', $now);
        $notice = '';
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $span = ((int) $to->format('Y') - (int) $from->format('Y')) * 12 + (int) $to->format('n') - (int) $from->format('n') + 1;
        if ($span > ExtendedMemberPayment::DUES_MAX_MONTHS) {
            $from = $to->modify('-' . (ExtendedMemberPayment::DUES_MAX_MONTHS - 1) . ' months');
            $notice = 'The report covers at most ' . ExtendedMemberPayment::DUES_MAX_MONTHS . ' months, so it starts from ' . $from->format('M Y') . '.';
        }
        $zoneId = (int) $request->get('zone_id', 0);

        return [
            'fund' => $fund,
            'from' => $from,
            'to' => $to,
            'zone_id' => $zoneId ?: null,
            'notice' => $notice,
            'form' => [
                'fund_type_id' => $fund ? (int) $fund->id : '',
                'from_month' => (int) $from->format('n'),
                'from_year' => (int) $from->format('Y'),
                'to_month' => (int) $to->format('n'),
                'to_year' => (int) $to->format('Y'),
                'zone_id' => $zoneId ?: '',
            ],
        ];
    }

    /** First day of the month given by ?{prefix}_month=&{prefix}_year=, or $default when missing/invalid. */
    private function monthFromRequest(string $prefix, \DateTimeImmutable $default): \DateTimeImmutable
    {
        $month = (int) Yii::$app->request->get($prefix . '_month', 0);
        $year = (int) Yii::$app->request->get($prefix . '_year', 0);
        if ($month < 1 || $month > 12 || $year < ExtendedMemberPayment::MIN_YEAR || $year > (int) date('Y') + 2) {
            return $default;
        }
        return $default->setDate($year, $month, 1);
    }

    // ------------------------------------------------------------------ fund types

    /** Fund list with an add/edit form (?id= edits that fund). */
    public function actionFundTypes($id = null)
    {
        $institutionId = $this->institutionId();
        ExtendedFundType::ensureDefaults($institutionId, $this->currentUserId());
        $model = $id ? $this->findFundType((int) $id) : new ExtendedFundType(['active' => 1, 'sort_order' => 0]);

        return $this->render('fund-types', [
            'model' => $model,
            'funds' => ExtendedFundType::forInstitution($institutionId, false),
        ]);
    }

    /** Creates or updates a fund. */
    public function actionFundTypeSave($id = null)
    {
        $institutionId = $this->institutionId();
        $model = $id ? $this->findFundType((int) $id) : new ExtendedFundType(['active' => 1]);
        $isNew = $model->isNewRecord;

        if ($model->load(Yii::$app->request->post())) {
            $model->institutionid = $institutionId;
            if ($isNew) {
                $model->created_by = $this->currentUserId();
            } else {
                $model->updated_by = $this->currentUserId();
            }
            if ($model->save()) {
                $this->sessionAddFlashArray('success', 'Fund ' . Html::encode($model->code) . ($isNew ? ' added.' : ' updated.'));
                return $this->redirect(['payment/fund-types']);
            }
        }

        return $this->render('fund-types', [
            'model' => $model,
            'funds' => ExtendedFundType::forInstitution($institutionId, false),
        ]);
    }

    /** Ajax: activates or deactivates a fund. Inactive funds keep their history but can't be chosen for new payments. */
    public function actionFundTypeToggle()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $model = $this->findFundType((int) Yii::$app->request->post('id'));
        $model->active = $model->active ? 0 : 1;
        $model->updated_by = $this->currentUserId();
        if ($model->save(false, ['active', 'updated_by'])) {
            return ['status' => 'success', 'active' => (int) $model->active];
        }
        return ['status' => 'error'];
    }

    private function findFundType(int $id): ExtendedFundType
    {
        $model = ExtendedFundType::findOne(['id' => $id, 'institutionid' => $this->institutionId()]);
        if (!$model) {
            throw new NotFoundHttpException('Fund not found.');
        }
        return $model;
    }
}
