# Payments and Voter Lists (Phases 1–3)

Admins can record subscription and fund payments for a family (Phase 1), see who owes what and record expiry dates (Phase 2), and export AGM/election voter lists for any as-on date (Phase 3), which use the payments and expiry dates.

## Overview

- **Funds**: each church has its own list of funds (`fund_type`). Four defaults are created the first time someone opens a payments page:
  - MS · Monthly subscription (monthly, used for voting)
  - MF (monthly)
  - CMF (monthly)
  - CEM · Cemetery maintenance fund (financial year)

  Admins can add more funds, rename them, set a monthly rate and turn them off under **Payments → Fund Types**.
- **Frequencies** (`common/enums/PaymentFrequency.php`):
  - Monthly, Bi-monthly, Quarterly and Half-yearly can start in any month and can run into the next year (for example, Dec 2026 – Feb 2027).
  - Calendar year always runs Jan – Dec.
  - Financial year always runs Apr – Mar.

  The admin picks only a month and a year. The period is saved as `period_from` / `period_to` dates.
- **Payment modes** (`common/enums/PaymentMode.php`): cash, cheque, bank transfer, UPI.
- **One receipt, many lines**: one `member_payment` row holds the receipt details. It can have 1–10 `member_payment_item` lines, one per fund and period.
- **Overlap check**: if any day of a new line falls inside a period already paid for the same family and fund, the payment is refused. For example, MS Mar–Apr 2026 is already paid and the admin adds MS FY 2026-27. Lines on the same receipt are also checked against each other. A row lock on the member prevents two admins saving overlapping periods at the same time.
- **Receipt number** is optional. When entered, it must be unique within the church.
- **No edit or delete** of payments in this phase.
- **Per-family now, per-person later**: every line has `paid_for` = `family` for now. The column already accepts `member` / `spouse`, so per-person payments can be added later without changing the schema.

## Screens (backend)

| Menu | Route | Privilege |
|---|---|---|
| Payments → Member Payments | `/payment/index` (search) → `/payment/member/<memberid>` (family page) | Manage Member Payments |
| Payments → Payment Register | `/payment/register` (+ Excel download) | View Payment Reports |
| Payments → Dues Report | `/payment/dues` (+ Excel download) | View Payment Reports |
| Member → Voter Lists | `/voter-list/index` → `/voter-list/view?date=YYYY-MM-DD` | Manage Voter Lists |
| Payments → Fund Types | `/payment/fund-types` | Manage Fund Types |

The member edit form also has a **Payments →** link, shown to users with Manage Member Payments.

## Files

```
common/enums/PaymentFrequency.php
common/enums/PaymentMode.php
common/models/basemodels/FundType.php
common/models/basemodels/MemberPayment.php
common/models/basemodels/MemberPaymentItem.php
common/models/extendedmodels/ExtendedFundType.php
common/models/extendedmodels/ExtendedMemberPayment.php
common/models/extendedmodels/ExtendedMemberPaymentItem.php
backend/controllers/PaymentController.php
backend/views/payment/index.php
backend/views/payment/member.php
backend/views/payment/register.php
backend/views/payment/fund-types.php
backend/views/payment/dues.php                 (phase 2)
common/models/basemodels/VoterList.php         (phase 3)
common/models/basemodels/VoterListBatch.php    (phase 3)
common/models/basemodels/VoterListEntry.php    (phase 3)
common/models/extendedmodels/ExtendedVoterList.php       (phase 3: the rules)
common/models/extendedmodels/ExtendedVoterListBatch.php  (phase 3)
common/models/extendedmodels/ExtendedVoterListEntry.php  (phase 3)
backend/controllers/VoterListController.php    (phase 3)
backend/views/voter-list/index.php             (phase 3)
backend/views/voter-list/view.php              (phase 3)
backend/assets/theme/css/payment.css
backend/assets/theme/js/Remember.payment.ui.js
backend/views/layouts/AdminMain.php            (modified: Payments menu; phase 3: Voter Lists under Member)
backend/views/member/_form.php                 (modified: Payments link; phase 2: expiry date fields)
backend/controllers/MemberController.php       (modified, phase 2: DOB/expiry checks on save; export columns)
common/models/basemodels/Member.php            (modified, phase 2: expiry columns)
```

## Database Setup (Phase 1)

The project doesn't use migrations. Run this SQL by hand on each environment.

### 1. Tables

```sql
CREATE TABLE IF NOT EXISTS `fund_type` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `institutionid` INT(11) NOT NULL,
  `code` VARCHAR(20) NOT NULL COMMENT 'Short code, e.g. MS, MF, CMF',
  `name` VARCHAR(100) NOT NULL,
  `default_frequency` VARCHAR(20) DEFAULT NULL COMMENT 'PaymentFrequency enum value',
  `monthly_rate` DECIMAL(10,2) DEFAULT NULL COMMENT 'Suggested amount per month; NULL = no suggestion',
  `required_for_voting` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = must be paid for voter list',
  `sort_order` INT(11) NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` INT(11) DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fund_type_code` (`institutionid`, `code`),
  CONSTRAINT `fk_fund_type_institution` FOREIGN KEY (`institutionid`) REFERENCES `institution` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE IF NOT EXISTS `member_payment` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `institutionid` INT(11) NOT NULL,
  `memberid` INT(11) NOT NULL COMMENT 'Family (member row) the receipt belongs to',
  `receipt_no` VARCHAR(50) DEFAULT NULL COMMENT 'Optional; unique per institution when given',
  `payment_date` DATE NOT NULL,
  `payment_mode` VARCHAR(20) NOT NULL COMMENT 'PaymentMode enum value',
  `reference_no` VARCHAR(100) DEFAULT NULL COMMENT 'Cheque / transaction no.',
  `total_amount` DECIMAL(12,2) NOT NULL,
  `remarks` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` INT(11) DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member_payment_receipt` (`institutionid`, `receipt_no`),
  KEY `idx_member_payment_member` (`institutionid`, `memberid`),
  KEY `idx_member_payment_date` (`institutionid`, `payment_date`),
  KEY `fk_member_payment_member` (`memberid`),
  CONSTRAINT `fk_member_payment_institution` FOREIGN KEY (`institutionid`) REFERENCES `institution` (`id`),
  CONSTRAINT `fk_member_payment_member` FOREIGN KEY (`memberid`) REFERENCES `member` (`memberid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE IF NOT EXISTS `member_payment_item` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `payment_id` INT(11) NOT NULL,
  `institutionid` INT(11) NOT NULL,
  `memberid` INT(11) NOT NULL,
  `fund_type_id` INT(11) NOT NULL,
  `frequency` VARCHAR(20) NOT NULL COMMENT 'PaymentFrequency enum value',
  `paid_for` ENUM('family','member','spouse') NOT NULL DEFAULT 'family',
  `period_from` DATE NOT NULL,
  `period_to` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_coverage` (`institutionid`, `memberid`, `fund_type_id`, `period_from`, `period_to`),
  KEY `fk_member_payment_item_payment` (`payment_id`),
  KEY `fk_member_payment_item_fund` (`fund_type_id`),
  KEY `fk_member_payment_item_member` (`memberid`),
  CONSTRAINT `fk_member_payment_item_payment` FOREIGN KEY (`payment_id`) REFERENCES `member_payment` (`id`),
  CONSTRAINT `fk_member_payment_item_fund` FOREIGN KEY (`fund_type_id`) REFERENCES `fund_type` (`id`),
  CONSTRAINT `fk_member_payment_item_member` FOREIGN KEY (`memberid`) REFERENCES `member` (`memberid`),
  CONSTRAINT `chk_member_payment_item_period` CHECK (`period_to` >= `period_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
```

MySQL/MariaDB allow many `NULL`s in a unique key. So many receipts can have no `receipt_no` and still satisfy `uq_member_payment_receipt`.

### 2. Privileges

```sql
INSERT INTO `privilege` (`PrivilegeID`, `Description`, `Code`) VALUES
  ('d4955ad5-d7aa-435f-9234-607ea83b66fb', 'Manage Member Payments', NULL),
  ('64e842dd-1997-409c-b54d-17b786a5f8bb', 'View Payment Reports', NULL),
  ('6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5', 'Manage Fund Types', NULL);

INSERT INTO `auth_item` (`name`, `type`, `description`, `rule_name`, `data`, `created_at`, `updated_at`) VALUES
  ('d4955ad5-d7aa-435f-9234-607ea83b66fb', 2, 'Manage Member Payments', NULL, NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
  ('64e842dd-1997-409c-b54d-17b786a5f8bb', 2, 'View Payment Reports',   NULL, NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
  ('6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5', 2, 'Manage Fund Types',      NULL, NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());
```

### 3. Rollback (if needed)

```sql
DROP TABLE IF EXISTS `member_payment_item`;
DROP TABLE IF EXISTS `member_payment`;
DROP TABLE IF EXISTS `fund_type`;
DELETE FROM `auth_item_child` WHERE `child` IN ('d4955ad5-d7aa-435f-9234-607ea83b66fb','64e842dd-1997-409c-b54d-17b786a5f8bb','6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5');
DELETE FROM `institutionprivilege` WHERE `PrivilegeID` IN ('d4955ad5-d7aa-435f-9234-607ea83b66fb','64e842dd-1997-409c-b54d-17b786a5f8bb','6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5');
DELETE FROM `auth_item` WHERE `name` IN ('d4955ad5-d7aa-435f-9234-607ea83b66fb','64e842dd-1997-409c-b54d-17b786a5f8bb','6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5');
DELETE FROM `privilege` WHERE `PrivilegeID` IN ('d4955ad5-d7aa-435f-9234-607ea83b66fb','64e842dd-1997-409c-b54d-17b786a5f8bb','6e19f3e2-cfd6-4cd1-aabc-ed9993a6c1d5');
```

## Setup per church (Phase 1)

1. **Superadmin**: Institutions → the church → **Privileges** (`/rbac/privileges?id=<institutionid>`). Tick the three payment privileges and save. Leave the ones already ticked as they are, because saving stores the whole list.
2. **Church admin**: give the privileges to the right roles (Roles → privileges). The role screen only lists privileges turned on in step 1, so the payment ones won't appear until step 1 is done.
3. Open **Payments → Member Payments**. The four default funds are created on this first visit. Then check **Fund Types** and set monthly rates if wanted. A rate fills in a suggested amount (rate × number of months), which the admin can change.

## Phase 2: dues report, expiry dates, export columns

### Dues report (Payments → Dues Report)

- Pick a fund (defaults to the voting fund, MS), a month range (defaults to the start of the current financial year up to this month, at most 36 months) and optionally a zone.
- Lists every family with at least one unpaid month: zone, membership no., head of family, family, head of family's phone, paid up to, unpaid months (count and ranges such as "Apr 2026 – Jun 2026, Sep 2026") and the amount due when the fund has a monthly rate.
- A month counts as paid when a family payment line for that fund covers any day of it.
- Families who joined during the range (Member Since) owe only from their joining month.
- Left out: staff, and families where the member is inactive and there is no active spouse.
- Sorted by zone (families with no zone last), then membership no. in natural order. The membership no. links to the family's payments page for users who can record payments.

### Expiry dates (member edit form)

- New **Expiry Date** (after Confirmed) and **Spouse Expiry Date** (after Confirmed Spouse), on member records only, not staff.
- Optional; empty means not expired. They are used **only** by the Phase 3 voter export. The app directory, notifications and approvals ignore them, and dependants have none.
- Admin-only: they are saved directly by the backend form and never go through the app's temp/approval tables.
- A save only changes an expiry date when the form sent that field, so other screens posting to the same save code can't clear it.

### Date of birth check

The member form's date picker already blocked future dates. The server now refuses them too ("Member/Spouse date of birth can't be in the future"). Missing dates of birth will be listed in the Phase 3 voter export's "not eligible and why" sheet.

### Members export (General tab)

Three kinds of columns are added, each repeated on every row of a family, like the other family columns:

- **Member Expiry Date** after Member Confirmed.
- **Spouse Expiry Date** after Spouse Confirmed.
- **<fund> Paid Up To** for each active fund, after Zone (for example "MS Paid Up To: Feb 2027"). It's the end of the latest period paid, blank when never paid.

If the Phase 1 or Phase 2 SQL hasn't been run on a server yet, the export and member form simply leave these columns and fields out.

### Phase 2 SQL

```sql
ALTER TABLE `member`
  ADD COLUMN `member_expiry_date` DATE NULL DEFAULT NULL COMMENT 'Voter lists only' AFTER `member_dob`,
  ADD COLUMN `spouse_expiry_date` DATE NULL DEFAULT NULL COMMENT 'Voter lists only' AFTER `spouse_dob`,
  ALGORITHM=INSTANT;
```

How it runs:

- `ALGORITHM=INSTANT`: only the table definition changes. Existing member rows are not rewritten, so it finishes in a moment however many members a server has. Instant adding with `AFTER` needs MariaDB 10.4+ or MySQL 8.0.29+. `member` is InnoDB, `ROW_FORMAT=DYNAMIC` and has no FULLTEXT index, so nothing on the table rules it out (dev runs MariaDB 11.4).
- No `LOCK` clause: an instant change doesn't block reads or writes, apart from a brief metadata lock. MySQL refuses any `LOCK` other than `DEFAULT` together with `INSTANT`, so leaving it out keeps the statement valid on both MariaDB and MySQL.
- If a server can't do it instantly (an older version), the statement fails with an error and changes nothing. Then run it with `ALGORITHM=INPLACE, LOCK=NONE` instead: that rebuilds the table online, and reads and writes keep working while it runs.
- Servers where this SQL has already been run need nothing more: the options change only how the ALTER is applied, not the result.

Checked before adding: every stored procedure that inserts into `member` names its columns, the `member.*` selects return rows to PHP by column name, and the table has no triggers, so the new columns don't affect them.

Rollback:

```sql
ALTER TABLE `member` DROP COLUMN `member_expiry_date`, DROP COLUMN `spouse_expiry_date`, ALGORITHM=INSTANT;
```

The rollback is instant on the same versions; otherwise use `ALGORITHM=INPLACE, LOCK=NONE` here too.

No new privileges: the dues report uses **View Payment Reports**, and expiry dates are edited by whoever can edit members.

## Phase 3: voter lists (Member → Voter Lists)

### How it works

1. **Member → Voter Lists**: pick any as-on date, past or future, and press Continue.
2. The page for that date shows the rules, how many people would be exported now, and how many aren't eligible (grouped by reason).
3. **Export N voters as batch 1** creates the list for that date (with an optional title such as "AGM 2026") and gives everyone a serial number from 1.
4. Exporting again for the **same date** later adds only people who are not in that list yet (for example, families who have since paid December's MS), as batch 2, with serials continuing (31, 32, …). Nobody appears twice for the same date.
5. A **different date** is a separate list that starts again from serial 1 and includes everyone eligible on that date, including people already in other dates' lists.

### Who is a voter on as-on date D

- Member and spouse only, one row each. Dependants and staff are never included. All membership types, confirmed or not.
- **Age:** the member is 21 or older **on D itself** (born on or before 31 Dec 2005 for 31 Dec 2026). Only the member's date of birth is checked; the spouse follows the member, even when the spouse is head of family.
- **Payment:** the voting fund (the fund marked "required for voting", MS by default) is paid for D's month: a payment line for that family covers that month.
- **Active and not expired:** checked for the member and the spouse separately (`active` / `active_spouse`, and Phase 2's expiry dates). An expiry date on or before D leaves that person out.
- **Not already in this date's list.**

Rules are saved on the list when it is first exported (`min_age`, `age_basis`, `fund_type_id`), so every batch for a date uses the same rules. To change the age rule for future lists, change `ExtendedVoterList::DEFAULT_AGE_BASIS` to `hof` (head of family's date of birth decides for both) or `each` (each person's own date of birth), and `DEFAULT_MIN_AGE` if needed. No schema change is needed.

### Downloads (Excel)

- **Batch N**: the voters of that batch. **Complete list**: every batch in serial order.
- Sheet 1 "Voters": serial no., name (with title), member or spouse, membership no., zone, age on D, address, batch, status. Ordered by zone (no zone last), membership no., member before spouse.
- Sheet 2 "Not eligible": everyone not in the list for D who fails a rule right now, with every reason, such as "MS not paid for Dec 2026", "Under 21 on 31 Dec 2026 (age 19)", "Member's date of birth missing" (shown on the spouse's row when the member's DOB decides), "Date of birth missing", "Inactive" or "Expired on 10 Dec 2026". This is also where missing dates of birth are flagged.
- **Download not-eligible list** works before any export, for chasing payments or missing dates of birth before the AGM.
- Names, membership no., zone, age and address are saved with each entry at export time, so a later download of an earlier batch shows them as they were.

### Withdrawing a voter

If a voter dies or must be removed after export, press **Withdraw** on their row and enter a reason. Their serial number stays and is never reused; downloads show them struck through with "Withdrawn: reason". **Restore** undoes it. A withdrawn person is not added again in a later batch for that date.

### Phase 3 SQL

Needs the Phase 1 and Phase 2 SQL first (it references `fund_type`, and the expiry dates are read from `member`).

```sql
CREATE TABLE IF NOT EXISTS `voter_list` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `institutionid` INT(11) NOT NULL,
  `as_on_date` DATE NOT NULL COMMENT 'Any date, past or future',
  `min_age` TINYINT(4) NOT NULL DEFAULT 21 COMMENT 'This age or older ON as_on_date',
  `age_basis` ENUM('member','hof','each') NOT NULL DEFAULT 'member' COMMENT 'Whose DOB decides: member (spouse follows), head of family, or each person',
  `fund_type_id` INT(11) DEFAULT NULL COMMENT 'Fund that must be paid for as_on_date''s month (MS)',
  `title` VARCHAR(150) DEFAULT NULL COMMENT 'Optional label, e.g. AGM 2026',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_voter_list_date` (`institutionid`, `as_on_date`),
  KEY `fk_voter_list_fund` (`fund_type_id`),
  CONSTRAINT `fk_voter_list_institution` FOREIGN KEY (`institutionid`) REFERENCES `institution` (`id`),
  CONSTRAINT `fk_voter_list_fund` FOREIGN KEY (`fund_type_id`) REFERENCES `fund_type` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE IF NOT EXISTS `voter_list_batch` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `voter_list_id` INT(11) NOT NULL,
  `institutionid` INT(11) NOT NULL,
  `batch_no` INT(11) NOT NULL COMMENT '1 = first export for the date, 2 = next ...',
  `voter_count` INT(11) NOT NULL DEFAULT 0,
  `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `generated_by` INT(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_voter_batch_no` (`voter_list_id`, `batch_no`),
  KEY `idx_voter_batch_institution` (`institutionid`),
  CONSTRAINT `fk_voter_batch_list` FOREIGN KEY (`voter_list_id`) REFERENCES `voter_list` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

CREATE TABLE IF NOT EXISTS `voter_list_entry` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `voter_list_id` INT(11) NOT NULL,
  `batch_id` INT(11) NOT NULL,
  `institutionid` INT(11) NOT NULL,
  `memberid` INT(11) NOT NULL,
  `person_type` ENUM('m','s') NOT NULL COMMENT 'm = member, s = spouse',
  `serial_no` INT(11) NOT NULL COMMENT 'Continues across batches; never reused',
  `voter_name` VARCHAR(200) NOT NULL COMMENT 'Snapshot at export time',
  `memberno` VARCHAR(75) DEFAULT NULL,
  `zone_name` VARCHAR(255) DEFAULT NULL,
  `dob` DATE DEFAULT NULL,
  `age_on_date` TINYINT(4) DEFAULT NULL,
  `address` VARCHAR(500) DEFAULT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'included' COMMENT 'included / withdrawn',
  `withdrawn_reason` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_voter_person` (`voter_list_id`, `memberid`, `person_type`),
  UNIQUE KEY `uq_voter_serial` (`voter_list_id`, `serial_no`),
  KEY `idx_voter_entry_batch` (`batch_id`),
  KEY `idx_voter_entry_institution` (`institutionid`),
  KEY `fk_voter_entry_member` (`memberid`),
  CONSTRAINT `fk_voter_entry_list` FOREIGN KEY (`voter_list_id`) REFERENCES `voter_list` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_voter_entry_batch` FOREIGN KEY (`batch_id`) REFERENCES `voter_list_batch` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_voter_entry_member` FOREIGN KEY (`memberid`) REFERENCES `member` (`memberid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

INSERT INTO `privilege` (`PrivilegeID`, `Description`, `Code`) VALUES
  ('3eda000b-9a8f-42c7-b284-cac82f07534b', 'Manage Voter Lists', NULL);

INSERT INTO `auth_item` (`name`, `type`, `description`, `rule_name`, `data`, `created_at`, `updated_at`) VALUES
  ('3eda000b-9a8f-42c7-b284-cac82f07534b', 2, 'Manage Voter Lists', NULL, NULL, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());
```

### Setup per church (Phase 3)

1. Superadmin: tick **Manage Voter Lists** on the church's **Privileges** page (`/rbac/privileges?id=<institutionid>`).
2. Church admin: give it to the right role. The **Voter Lists** item then appears under the **Member** menu.
3. Check under **Payments → Fund Types** that MS is marked "required for voting". It is by default.

Rollback:

```sql
DROP TABLE IF EXISTS `voter_list_entry`;
DROP TABLE IF EXISTS `voter_list_batch`;
DROP TABLE IF EXISTS `voter_list`;
DELETE FROM `auth_item_child` WHERE `child` = '3eda000b-9a8f-42c7-b284-cac82f07534b';
DELETE FROM `institutionprivilege` WHERE `PrivilegeID` = '3eda000b-9a8f-42c7-b284-cac82f07534b';
DELETE FROM `auth_item` WHERE `name` = '3eda000b-9a8f-42c7-b284-cac82f07534b';
DELETE FROM `privilege` WHERE `PrivilegeID` = '3eda000b-9a8f-42c7-b284-cac82f07534b';
```

## Mobile app: last payments (`GET v3/member/get-last-payments`)

New endpoint for the app: `GET v3/member/get-last-payments` (usual `AuthToken` header, no parameters). It returns one line of text per fund the logged-in family has paid, giving the period of its latest payment. Funds never paid are left out. The login response is unchanged.

```json
{
  "statusCode": 200,
  "message": "",
  "data": {
    "lastPayments": [
      "Monthly subscription - Feb 2027 to Apr 2027",
      "MF - Jan 2027",
      "Cemetery maintenance fund - Apr 2026 to Mar 2027"
    ]
  }
}
```

- Always the caller's own family: the member is taken from the session (`usermember`), never from the request, so nobody can read another family's payments.
- Each line is the fund name (as set under Payments → Fund Types), " - ", then the period of the latest payment as `Mon YYYY to Mon YYYY`. A single month is shown once (`MF - Jan 2027`).
- **Latest** means the payment whose period ends last, so the end month is the family's "paid up to" month. If two end on the same day, the newer payment wins.
- Lines follow the fund order of the Fund Types page. Only active funds are included.
- The member and the spouse logins get the same family data (payments are per family). When per-person payments are added later, each also gets their own.
- `lastPayments: []` for staff, for a family that has paid nothing, for a church with no funds set up, or if the payment tables are missing. On an unexpected error: `500`, "An error occurred while processing the request" (logged).
- Three small indexed queries.

Code: `MemberController::actionGetLastPayments()` (api/modules/v3) and `ExtendedMemberPaymentItem::lastPaymentLines()`.

## Index for fund and period lookups (after Phase 3)

The dues report, the voter list check and the dues "paid up to" column read one church's lines for one fund and period, across all families. The Phase 1 index `idx_item_coverage` has `memberid` right after `institutionid`, so those queries would scan every payment line of the church as payments build up over the years. This index lets them read only the lines of that fund that end on or after the start of the period.

```sql
ALTER TABLE `member_payment_item`
  ADD KEY `idx_item_fund_period` (`institutionid`, `fund_type_id`, `period_to`, `period_from`),
  ALGORITHM=INPLACE, LOCK=NONE;
```

- `ALGORITHM=INPLACE`: InnoDB builds the index inside the existing table instead of copying the whole table.
- `LOCK=NONE`: reads and writes (saving payments, the dues report) keep working while it builds. Only a brief metadata lock is taken at the start and the end.
- If the server can't honour either option, the statement fails with an error instead of quietly locking the table, so nothing is blocked by surprise. Both options work on MariaDB 10.0+ and MySQL 5.6+; the dev server runs MariaDB 11.4.
- Adding the index doesn't change any data.

Run it once per server, after the Phase 1 SQL.

Rollback:

```sql
ALTER TABLE `member_payment_item` DROP KEY `idx_item_fund_period`, ALGORITHM=INPLACE, LOCK=NONE;
```

## Not yet built

- Edit and delete of payments.
- Per-person payments (`paid_for` = member / spouse) in the payment form. The voter list already honours them.
