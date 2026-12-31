<?php

namespace backend\controllers;

use Yii;
use DateTimeImmutable;
use yii\data\ActiveDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use common\models\extendedmodels\ExtendedMemberPayment;
use common\models\extendedmodels\ExtendedVoterList;
use common\models\extendedmodels\ExtendedVoterListBatch;
use common\models\extendedmodels\ExtendedVoterListEntry;

/**
 * Voter lists for AGM and elections (Member → Voter Lists).
 *
 * The admin picks any as-on date. The first export for that date creates its list; every later
 * export for the same date adds only people who are not in it yet. Lists for different dates are
 * independent. Rules live in ExtendedVoterList.
 */
class VoterListController extends BaseController
{
    /** Export voter lists, download them and withdraw entries. */
    const PRIV_MANAGE_VOTER_LISTS = '3eda000b-9a8f-42c7-b284-cac82f07534b';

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
                    'create-batch' => ['POST'],
                    'withdraw' => ['POST'],
                    'restore' => ['POST'],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!Yii::$app->user->can(self::PRIV_MANAGE_VOTER_LISTS)) {
            throw new ForbiddenHttpException('You are not allowed to perform the requested action');
        }
        return true;
    }

    private function institutionId(): int
    {
        return (int) $this->currentUser()->institutionid;
    }

    /** Pick an as-on date; earlier lists. */
    public function actionIndex()
    {
        return $this->render('index', [
            'lists' => ExtendedVoterList::overview($this->institutionId()),
            'votingFund' => ExtendedVoterList::votingFund($this->institutionId()),
        ]);
    }

    /** One as-on date: rules, what the next export would add, earlier batches and the voters. */
    public function actionView($date = '')
    {
        $institutionId = $this->institutionId();
        $asOn = $this->asOnDate((string) $date);
        $list = ExtendedVoterList::forDate($institutionId, $asOn);
        $rules = ExtendedVoterList::rulesFor($institutionId, $list);
        $preview = ExtendedVoterList::evaluate($institutionId, $asOn, $rules['min_age'], $rules['age_basis'], $rules['fund'],
            $list ? ExtendedVoterList::existingKeys($list->id) : []);

        // Not-eligible reasons grouped for the summary ("MS not paid for Dec 2026" => 40)
        $reasonCounts = [];
        foreach ($preview['excluded'] as $person) {
            foreach ($person['reasons'] as $reason) {
                $key = preg_replace('/ \(age \d+\)$/', '', $reason);
                $key = preg_replace('/^Expired on .*/', 'Expired', $key);
                $reasonCounts[$key] = ($reasonCounts[$key] ?? 0) + 1;
            }
        }
        arsort($reasonCounts);

        $batches = [];
        $entries = null;
        $counts = ['included' => 0, 'withdrawn' => 0];
        if ($list) {
            $serials = ExtendedVoterListBatch::serialRanges((int) $list->id);
            foreach (ExtendedVoterListBatch::find()->where(['voter_list_id' => $list->id])->orderBy(['batch_no' => SORT_ASC])->all() as $batch) {
                $batches[] = ['batch' => $batch, 'serials' => $serials[(int) $batch->id] ?? [0, 0]];
            }
            $entries = new ActiveDataProvider([
                'query' => ExtendedVoterListEntry::find()->where(['voter_list_id' => $list->id])->with('batch')->orderBy(['serial_no' => SORT_ASC]),
                'pagination' => ['pageSize' => 100],
                'sort' => false,
            ]);
            foreach (ExtendedVoterListEntry::find()->select(['status', 'n' => 'COUNT(*)'])->where(['voter_list_id' => $list->id])->groupBy('status')->asArray()->all() as $row) {
                $counts[$row['status']] = (int) $row['n'];
            }
        }

        return $this->render('view', [
            'asOn' => $asOn,
            'list' => $list,
            'rules' => $rules,
            'newCount' => count($preview['eligible']),
            'excludedCount' => count($preview['excluded']),
            'reasonCounts' => $reasonCounts,
            'batches' => $batches,
            'entries' => $entries,
            'counts' => $counts,
        ]);
    }

    /** Export the next batch for a date (creates the list on the first export). */
    public function actionCreateBatch()
    {
        $request = Yii::$app->request;
        $asOn = $this->asOnDate((string) $request->post('date', ''));
        $result = ExtendedVoterList::createBatch($this->institutionId(), $asOn, trim((string) $request->post('title', '')), $this->currentUserId());
        $this->sessionAddFlashArray($result['success'] ? 'success' : 'error', $result['message'], true);
        $params = ['voter-list/view', 'date' => $asOn->format('Y-m-d')];
        if ($result['batch']) {
            $params['new'] = $result['batch']->id;
        }
        return $this->redirect($params);
    }

    /**
     * Excel download for a date.
     *
     * @param string $what batch (one batch), all (every batch, serial order) or excluded (only the not-eligible sheet)
     */
    public function actionDownload($date = '', $what = 'all', $batch = null)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $institutionId = $this->institutionId();
        $asOn = $this->asOnDate((string) $date);
        $list = ExtendedVoterList::forDate($institutionId, $asOn);
        if (!in_array($what, ['batch', 'all', 'excluded'], true)) {
            throw new BadRequestHttpException('Unknown download.');
        }
        if ($what !== 'excluded' && !$list) {
            throw new NotFoundHttpException('No voter list for this date yet.');
        }
        $batchModel = null;
        if ($what === 'batch') {
            $batchModel = ExtendedVoterListBatch::findOne(['id' => (int) $batch, 'voter_list_id' => $list->id, 'institutionid' => $institutionId]);
            if (!$batchModel) {
                throw new NotFoundHttpException('Batch not found.');
            }
        }
        $rules = ExtendedVoterList::rulesFor($institutionId, $list);
        $dateLabel = $asOn->format('d M Y');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $border = ['borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['argb' => 'FF808080']]]];

        // Sheet 1: voters
        if ($what !== 'excluded') {
            $query = ExtendedVoterListEntry::find()->where(['voter_list_id' => $list->id])->with('batch')->orderBy(['serial_no' => SORT_ASC]);
            if ($batchModel) {
                $query->andWhere(['batch_id' => $batchModel->id]);
            }
            $entries = $query->all();
            $sheet->setTitle('Voters');
            $heading = 'Voter list as on ' . $dateLabel . ($list->title ? ' · ' . $list->title : '')
                . ($batchModel ? ' · Batch ' . $batchModel->batch_no : ' · Complete list');
            $sheet->setCellValue('A1', $heading);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
            $sheet->setCellValue('A2', 'Rules: ' . ExtendedVoterList::rulesLabel($rules, $asOn));
            $headers = ['Serial no.', 'Name', 'Member / Spouse', 'Membership no.', 'Zone', 'Age on ' . $dateLabel, 'Address', 'Batch', 'Status'];
            $sheet->fromArray($headers, null, 'A4');
            $sheet->getStyle('A4:I4')->getFont()->setBold(true);
            // Names, addresses and reasons go in as plain strings: setCellValue() would turn "=..." into a formula
            $r = 5;
            foreach ($entries as $e) {
                $withdrawn = $e->status === ExtendedVoterListEntry::STATUS_WITHDRAWN;
                $sheet->setCellValue('A' . $r, (int) $e->serial_no)
                    ->setCellValueExplicit('B' . $r, (string) $e->voter_name, DataType::TYPE_STRING)
                    ->setCellValue('C' . $r, $e->personLabel)
                    ->setCellValueExplicit('D' . $r, (string) $e->memberno, DataType::TYPE_STRING)
                    ->setCellValueExplicit('E' . $r, (string) $e->zone_name, DataType::TYPE_STRING)
                    ->setCellValue('F' . $r, $e->age_on_date !== null ? (int) $e->age_on_date : '')
                    ->setCellValueExplicit('G' . $r, (string) $e->address, DataType::TYPE_STRING)
                    ->setCellValue('H' . $r, $e->batch ? (int) $e->batch->batch_no : '')
                    ->setCellValueExplicit('I' . $r, $withdrawn ? 'Withdrawn: ' . $e->withdrawn_reason : 'Included', DataType::TYPE_STRING);
                if ($withdrawn) {
                    $sheet->getStyle('A' . $r . ':I' . $r)->getFont()->setStrikethrough(true)->getColor()->setARGB('FF888888');
                }
                $r++;
            }
            $sheet->getStyle('A4:I' . max(4, $r - 1))->applyFromArray($border);
            foreach (['A' => 10, 'B' => 32, 'C' => 16, 'D' => 18, 'E' => 24, 'F' => 14, 'G' => 50, 'H' => 8, 'I' => 24] as $col => $width) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }
            $sheet->getStyle('G5:G' . max(5, $r - 1))->getAlignment()->setWrapText(true);
            $sheet->freezePane('A5');
            $sheet->setAutoFilter('A4:I' . max(4, $r - 1));
            $sheet = $spreadsheet->createSheet();
        }

        // Sheet 2 (or only sheet): people not in the list for this date, and why, as of now
        $preview = ExtendedVoterList::evaluate($institutionId, $asOn, $rules['min_age'], $rules['age_basis'], $rules['fund'],
            $list ? ExtendedVoterList::existingKeys($list->id) : []);
        $sheet->setTitle('Not eligible');
        $sheet->setCellValue('A1', 'Not eligible for ' . $dateLabel . ' (checked ' . date('d M Y, h:i A') . ')');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', 'Everyone not in the list for this date who fails a rule, with every reason. People who now pass all rules will be in the next export.');
        $sheet->fromArray(['Membership no.', 'Name', 'Member / Spouse', 'Zone', 'Age on ' . $dateLabel, 'Reasons'], null, 'A4');
        $sheet->getStyle('A4:F4')->getFont()->setBold(true);
        $r = 5;
        foreach ($preview['excluded'] as $p) {
            $sheet->setCellValueExplicit('A' . $r, $p['memberno'], DataType::TYPE_STRING)
                ->setCellValueExplicit('B' . $r, (string) $p['name'], DataType::TYPE_STRING)
                ->setCellValue('C' . $r, $p['person_label'])
                ->setCellValueExplicit('D' . $r, (string) $p['zone'], DataType::TYPE_STRING)
                ->setCellValue('E' . $r, $p['age'] !== null ? $p['age'] : '')
                ->setCellValue('F' . $r, implode('; ', $p['reasons']));
            $r++;
        }
        $sheet->getStyle('A4:F' . max(4, $r - 1))->applyFromArray($border);
        foreach (['A' => 18, 'B' => 32, 'C' => 16, 'D' => 24, 'E' => 14, 'F' => 70] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->freezePane('A5');
        $sheet->setAutoFilter('A4:F' . max(4, $r - 1));
        $spreadsheet->setActiveSheetIndex(0);

        $suffix = $what === 'batch' ? 'batch' . $batchModel->batch_no : ($what === 'all' ? 'complete' : 'not_eligible');
        $fileName = 'voters_' . $asOn->format('Y-m-d') . '_' . $suffix . '.xlsx';
        $filePath = tempnam(sys_get_temp_dir(), 'voters');
        (new Xlsx($spreadsheet))->save($filePath);
        return Yii::$app->response->sendFile($filePath, $fileName)->on(Response::EVENT_AFTER_SEND, function () use ($filePath) {
            @unlink($filePath);
        });
    }

    /** Withdraw a voter (for example after a death). The serial number is kept, never reused. */
    public function actionWithdraw()
    {
        $entry = $this->findEntry((int) Yii::$app->request->post('id'));
        $error = $entry->withdraw((string) Yii::$app->request->post('reason', ''));
        $this->sessionAddFlashArray($error ? 'error' : 'success', $error ?: 'Serial ' . $entry->serial_no . ' withdrawn.', true);
        return $this->redirectToEntry($entry);
    }

    public function actionRestore()
    {
        $entry = $this->findEntry((int) Yii::$app->request->post('id'));
        $entry->restore();
        $this->sessionAddFlashArray('success', 'Serial ' . $entry->serial_no . ' restored.', true);
        return $this->redirectToEntry($entry);
    }

    private function findEntry(int $id): ExtendedVoterListEntry
    {
        $entry = ExtendedVoterListEntry::findForInstitution($this->institutionId(), $id);
        if (!$entry) {
            throw new NotFoundHttpException('Voter not found.');
        }
        return $entry;
    }

    private function redirectToEntry(ExtendedVoterListEntry $entry)
    {
        $page = (int) Yii::$app->request->post('page', 1);
        return $this->redirect(['voter-list/view', 'date' => $entry->voterList->as_on_date, 'page' => max(1, $page)]);
    }

    /** As-on date from Y-m-d or "31 December 2026"; 400 when missing or out of range. */
    private function asOnDate(string $value): DateTimeImmutable
    {
        $value = trim($value);
        $date = ExtendedMemberPayment::parseDate($value);
        $year = $date ? (int) $date->format('Y') : 0;
        if (!$date || $year < ExtendedVoterList::MIN_YEAR || $year > (int) date('Y') + 5) {
            throw new BadRequestHttpException('Choose a valid as-on date.');
        }
        return $date;
    }
}
