# TCF Cost & Accounts Control — ERP v2.6

PHP 8.0+ (8.1–8.3 recommended) · MySQL 5.7.8+/8.x or MariaDB 10.3+ · cPanel, DirectAdmin, VPS, cloud or localhost.
No Composer, no Node, no command line, no internet access needed at run time.

## Install in 5 steps
1. In your hosting panel create a **MySQL database** and a **database user**, and add the user to the database with **ALL PRIVILEGES**.
2. Upload `tcf-erp.zip` with File Manager and **Extract** it where the system should live (e.g. `public_html/erp`).
3. Make sure these folders are writable (permission 755): `app`, `storage` and everything inside `storage`.
4. Open `https://your-domain/erp/install/` and follow the 6-step wizard.
5. Sign in, go to **Import from Excel**, and load your workbook.

The full beginner guide with screenshots is `docs/TCF_ERP_Installation_Guide.pdf` (download it from File Manager;
the docs folder is not visible on the web).

## After installation
- Settings → **Remove installer folder** (the installer is already locked).
- Turn on SSL, then Settings → `force_https = 1`.
- Add the daily backup cron job shown on the Settings page (examples in `docs/cron-examples.txt`).
- Backups → **Create backup now**, and download a copy.

## Updating to a newer version
1. Backups → Create backup now → Download.
2. Upload the new files over the old ones — **do not overwrite** `app/config.php` or the `storage` folder.
3. Sign in as Admin → Settings → **Run updates** (a banner appears when an update is waiting).

## Folder layout
```
index.php            the application (all pages: index.php?p=page)
install/             6-step installation wizard (locked after use)
cron.php             optional scheduled backup
app/                 program code + config.php (created by the installer) — not web-accessible
database/            migrations/ (applied automatically) + schema.sql (manual import option)
storage/             uploads, backups, logs, sessions, temp — not web-accessible
assets/              styles, fonts, charts (bundled locally)
docs/                guides + nginx / cron examples — not web-accessible
```

## What's new in v2.0
- Four sections: New Projects, Solar, Maintenance (R&M), Departmental Opex — each with its own dashboard and screens.
- Mobilization / Solar advance recovered by Recovery % in each bill (Final bill recovers the balance); Net Payable per bill; advances are never counted as payments.
- Maintenance: projects by Unit ID / School ID (campus list), bills, L.E (Latest Estimate) by budget head.
- Departmental Opex: staff list, monthly claims per person and head, staff advances adjusted in the next claim.
- Budget page (all 2026-27 heads) and Reports (any section, any date range; Excel download, print / PDF).
- Roles Section C, D, E (orange / purple / teal), same split as the master Excel. Accrual removed from the menu.
- Update guide: docs/TCF_ERP_v2_Update_and_User_Guide.pdf

## What's new in v2.1
- Solar Only projects (solar at existing schools, not new projects; Unit ID, Project Name, Contractor / Supplier, Build Year, Region, Programme, Unit Configuration): Solar → Solar Projects & Bills → "+ New Solar Only project". Counted in Solar dashboard, Solar budget and Solar reports only.
- "Maintenance" renamed to "School Building R&M" (menu, pages, Excel sheet names; the import accepts old and new sheet names).
- Staff advances: no refund — deducted automatically from the next claim(s) and closed by themselves.

## What's new in v2.2 / v2.3
- TCF website look (green / orange theme, TCF logo on sidebar, login, print, tab icon).
- Section F (pink): all solar entries that were with Section A or C (Solar Build Year, Solar Requisition / Awarded, solar bill supplier, HO Receiving / Handover, Solar Only project details).

## What's new in v2.4 (final batch before go-live)
- Admin → Budget Heads: add / edit / delete heads and amounts per year; copy a year to the next.
- Import from Excel → "Only the parts I tick": e.g. only Budget heads or only the R&M campus list; other ERP data is not touched.
- New Projects Material / OFM bills: HO Receiving + Handover entered by Section D.
- Opex advance recovery by % on each claim (blank = 0). Rule everywhere: blank Recovery % = 0; only the Final Bill recovers the whole remaining advance.

## What's new in v2.5
- Tax % on New Projects RB + Final and R&M RB + Final: Tax = Workdone x Tax % (blank % = typed Tax Amount, old bills unchanged).
- Optional "Amount Paid to Contractor" on every bill / claim (record only).
- Automatic payment email when Amount Paid + Payment date are saved: Admin → Contractor List (names + emails), Admin → Payment Emails (settings, test, log, resend). Staff emails on the Opex Staff list. Imports never send emails.

## What's new in v2.6
- Previous projects: Opening Retention Held and Opening Consultancy Paid (Section B) on the project page / Data sheet BL, BM.
  Retention Hold = Opening + 5% of building workdone; Opening Consultancy adds to Actual Consultancy and to paid totals (Payments, Budget).

## What's new in v2.7
- Management reports on A4 (print / Save as PDF): per section and "All sections", with key figures, budget bars, payments by type / category / region, top payees, month-wise chart, advances, pending by stage and age, optional detailed annex, signature lines and page numbers.

## What's new in v2.8
- Access: Reports, Budget, Import, Export and all Admin pages are Admin-only. Sections A–F see the menu up to Departmental Opex. New role "Management" sees only the 4 dashboards.
- Project Individual Report (A4): awarded vs paid by part (services, material/OFM, consultancy), advances, retention, donor, requisition, overall closing, with a red flag when services are paid ahead of material.
- Flagged Projects list; Yearly Closing Report (on-going projects for accruals, as-of date, Excel); Q1–Q4 buttons on Reports.
- New project field: Additional Donor Amount Received (Section A).

## What's new in v2.8.3
- Management role: the 4 dashboards only, with no links into details.
- Database update 012 switches off every account except Admin (Admin adds people again in Users & Access).
- Payment emails only for payments dated 05-Oct-2026 or later (update 011).

## v2.8.4
- Management role: dashboards show totals and charts only — lists with project / campus / contractor / staff names are hidden; no downloads; printing and right-click switched off for this role.

## v2.8.5
- Paid Till June 2026 / Paid Jul–Aug 2026: Section B (update 013).
- All data downloads (Excel) are Admin only; download buttons are hidden for everyone else and direct links are refused.

## v2.9.0
- Bill Trackers for Solar, School Building R&M and Departmental Opex (in-hand by stage, aging, month-wise received vs paid, by type, oldest in hand) with charts.
- New Projects Bill Tracker: charts (in-hand by stage, aging). Dashboard: "Bills by type" replaced by a "Cost at each stage" chart.
- Management can open the 4 dashboards and the 4 trackers (totals and charts only, no names).

## v2.9.1
- Fiscal Year Closing report (Budget & Reports): per year, all 4 sections — budget vs consumed, projects of the year closed in the year (awarded, actual, saving) and still on-going (accrual); A4 + Excel.

## v2.10.0
- Year-End Accrual & Cashflow (New Projects, Admin): active projects, consultancy, paid before / month-wise, accrual = bills submitted in Finance by 30 June unpaid, LE, Diff, Work done %, months typed per project (default 10% of awarded per month), next-year monthly cashflow; Excel in the Capex Accrual template layout (update 014).

## v2.10.1
- Accrual: only projects not closed (no Final bill submitted in Finance / paid by 30 June). Excel download now has live formulas (LE, Diff, Work done %, monthly cashflow, totals, check). Excel downloads recalculate on open.

## v2.10.2
- Departmental Opex entries that were with Section D move to Section C (update 015). Role names show the section owner: A Inam, B Irfan, C Abbas, D Naveed, E Ammad, F Amanullah.

## v2.10.3
- Payment emails: CC ammad.siddiqui@tcf.org.pk and m.irfan@tcf.org.pk (update 016, only if CC was blank); email asks the payee to acknowledge receipt.

## v2.10.4
- Payment emails name the bill type (Running Bill, Final Bill, Material Bill, OFM Bill, Consultancy Bill, Retention Bill, Solar Bill) instead of the bill number.

## v2.10.5
- Two more consultancy bills: BOQ Bill and Structural Assessment Bill (6 in total), same pattern as the others.

## v2.11.0
- Only the HO Receiving person adds bills/claims (C: NP running/final/consultancy/retention, R&M, Opex; D: Material/OFM; F: Solar & Solar Only). Admin always.
- Tax by % only on Running/Final (NP and R&M); old typed tax amounts locked (update 017).
- Opex "Paid till Sept (opening)" head-wise, entered by Section E, counted in consumption (update 018).

## v2.11.1
- Closed solar projects: closed cost moved from Solar Final bills (no dates) to the project field Solar Closed Cost (update 019); solar closing totals unchanged.
- Delete: C / D / F can delete bills they add, only before Finance submission (or payment); Admin always.

## v2.11.2
- School Building R&M: Consultancy bills (CB 01, 02 …) for projects in the Special Projects category (update 020).

## v2.11.3
- R&M Consultancy bills (v2.11.2) withdrawn — Special Projects stays a normal R&M budget head.
- R&M Special Projects: project entries by Section E (Ammad) instead of Section D (Naveed); D handles every other R&M head.

## v2.11.4
- Special Projects matched by name containing 'special' (works for 'Special Project' / 'Special Projects').

## v2.12.0
- R&M projects back to Naveed (D) for all heads (Special Projects change withdrawn).
- R&M Consultancy bills (Special Projects, with PR No.) and Solar Maintenance bills (Solar maintenance head, running-type with Tax %) — added by C, filled by E (update 021).

## v2.13.0
- Abbas (C) receives every bill (adds + HO Receiving / Handover) incl. Material, OFM, Solar, Solar Only; delete before Finance follows him.
- PR No. on New Projects consultancy bills (B). Scan ID after Submission in Finance (B: NP / Solar / Solar Only; E: R&M / Opex).
- ERP No. on every bill: FY-Section-Type-Serial, e.g. 2627-NP-RB-00045; existing bills numbered (update 022).

## What's new in v2.14.0
- New Projects **Material bills** carry the memo details, entered by Section B (Irfan): GRN Amount, De-Escalation, Invoice Amount Material / Transportation, GST %, Advance Recovery %, Adj. of Escalation / Savings, GST withheld %, Tax % on material + GST, Tax % on transportation. GST, Invoice with GST (= Workdone), deductions and Net Amount are calculated automatically.
- **Material advance** per project (Advances tab), recovered by the Recovery % typed on each material bill, never more than the balance. Advances page has a Material tab.
- Project → Bills tab shows a "Material bills — statement of account" table with totals.
- Old material bills (typed Workdone only) are not changed. Database update 023 only adds columns.
- Guide: see docs/TCF_ERP_v2.29_Complete_User_Guide.pdf

## What's new in v2.14.1
- Material bill is one single form: no separate box and no typed Workdone. The bill value is Invoice with GST, calculated from the Material / Transportation amounts.

## What's new in v2.14.2
- Excel download of material bills (Admin): one project, or all projects with one sheet per project, in the memo column order, with formulas and totals. Buttons on Project > Bills tab and Advances > Material.

## What's new in v2.14.3
- Material bills Excel download is also open to Section B (Irfan). All other downloads stay Admin only.

## What's new in v2.15.0
- New Projects dashboard: stage variances are like for like — each card compares the same projects at both stages (budgeted / awarded / closed) and shows how many.
- Budget Entry (Admin, was "Budget Heads"): all heads of a year on one screen with Save all; "Start next year" adds the next financial year and copies the heads.
- R&M Dashboard and Budget page: a Regional head counts 1 per region and Special Projects count 1 (Budgeted Nos / Awarded Nos); amounts still include every project.
- New Projects > Payments: accrual reference table, Paid to date column and Consumed % card removed.
- No database update.

## What's new in v2.15.1
- Old data: on any bill / claim dated up to 30 Sep 2026 (HO Receiving date, else Invoice Date; Opex: else the claim month) Section C (Abbas) can fill every box, in all four sections. Newer bills keep the normal split. No database update.

## What's new in v2.16.0 (database update 024 - nothing deleted)
1. Back button on every page; Back returns to the same place and filters.
2. Departmental Opex claims: PR No. (Section E).
3. Multi-select filters (tick several values, Apply).
4. Returned by Finance on every bill: history of submission date + Scan ID, then new submission.
5. Duplicate Invoice # in the same project and bill type is not saved.
6. Solar section is separate: solar details, solar bills and solar advance of New Projects are entered only from Solar Projects & Bills; every New Project is listed there automatically.
7. Abbas (C) receives and adds solar bills.
8. R&M: "Non-Budgeted" head in every year.
9. New Projects: Non-budgeted (Pitchlist) projects for consultancy bills (Section C / A / Admin).
10. R&M project: live campus lookup from Unit ID or School ID.
11. New Projects: Material Supplier Name, Material Awarded Amount (inside Total Award).
12. The temporary old-data access of Section C (v2.15.1) is removed.
13. A bill / claim is locked for everyone except Admin once its Payment date is saved.
14. Combined Bill Tracker (all four sections).
- Guide: docs/TCF_ERP_v2.29_Complete_User_Guide.pdf


## What's new in v2.16.1
- The side menu stays where you scrolled it when you open another page (it no longer jumps to the top).

## What's new in v2.16.2 (database update 025)
- Bill trackers have no year filter (New Projects Bill Tracker and Combined Bill Tracker show all bills in hand; Paid = current financial year).
- Special Projects already entered are treated as consultancy bills already paid on 30 Sep 2026 (R&M Special Projects entries and New Projects Pitchlist entries). One-time; nothing deleted. Special Projects are left out of the R&M stale list.

## What's new in v2.16.3
- Stage variances use exactly the projects of the top cards (all Budgeted / Awarded / Closed), so the counts and the later-stage amounts match the cards.

## What's new in v2.16.4
- Project page: the calculated totals (Donor Commitment, Total Construction Budget, Total Construction Award, Total Project Award, Rs/SFT, Contractor Profit %) change live while typing; they are stored on Save.

## What's new in v2.16.5 (database update 026)
- Contractor Profit % = (Total Construction Award + Expected Saving for OFM) / Engineering Estimate - 85%, for all projects (project page, dashboard average, reports).

## What's new in v2.16.6
- New Projects Dashboard: Saving from 2 LOA / OFM - total saving, number of projects and % of construction award, with a table by Build Year (totals only, visible to Management). The project box is renamed Expected Saving (2 LOA / OFM).

## What's new in v2.17.0 (database update 027)
- Who is paid on which bill: Contractor (Running & Final), Material Supplier (Material bills), OFM Supplier (OFM bills), Consultant (Consultancy bills), Solar Contractor (Solar bills). New name boxes on New Projects (OFM Supplier, Consultant; Solar Contractor in the Solar section) and R&M projects (OFM Supplier, Consultant). Each bill shows / pre-fills the right name; payment emails, trackers and reports use it.

## What's new in v2.17.1
- OFM Supplier and Consultant name boxes removed from the project pages (New Projects and R&M). The names are typed on the OFM / Consultancy bill; a new bill comes pre-filled from the last bill of the same type in that project.

## What's new in v2.17.2
- OFM and Consultancy bills: the supplier / consultant name is typed on each bill only (no pre-fill from earlier bills).

## What's new in v2.18.0 (database update 028)
- Solar Dashboard is one page with two parts: A. New Projects and B. Existing Schools / E-Compounds (established before 2023).
- Existing part: Flagship + FAS morning schools from the OMS list, solar status from the Solar Master Sheet; cards, three E-Compound filters (E-Compound solarized / Partially solarized / Non-solarized), region table, compound and school lists with search.
- Section F (Amanullah) and Admin can edit every field of an existing school, add a school, and upload a new OMS export or Solar Master File.

## What's new in v2.19.0 (database update 029)
1. Consultancy award = consultancy bills entered (plus opening consultancy paid): zero until a bill is entered; the budget is never used as the award. The typed Consultancy Award box is removed.
2. Non-budgeted (Pitchlist) projects are not shown in the New Projects list or dashboards; Projects page has a Pitchlist tab.
3. Solar Requisition Amount can be entered by Section A (on the New Projects page) as well as Section F.
4. Contractor / supplier / consultant / vendor name boxes all offer the same Contractor List (pick or type); a newly typed name is added to the list.
5. Existing schools solar: Budget Year box - an awarded amount entered with a Budget Year is charged to that year's Solar budget (Budget page shows the breakdown).

## What's new in v2.20.0 (database update 030)
- School Building R&M: head-only (fund) projects - one project per budget head and year (one per region for a Regional head) with only the head and its bills, for Special Projects, Solar R&M and Regional funds. Awarded, L.E and budget consumed follow the bills entered. Button on R&M Projects.

## What's new in v2.21.0 (database update 031)
- Statement of Account and IPC (Certificate of Payment) sheets, edited on screen and downloaded as PDF only (FPDF bundled in app/lib/fpdf):
  - New Projects Running / Final / Retention bills and the Mobilization advance: Statement of Account + IPC, both from the same figures.
  - New Projects Material bills: Material IPC.
  - School Building R&M Running / Final bills: IPC with Civil / Electrical / Plumbing split.
- New Projects: payment Stages tab on the project; a Running / Final bill picks its stages and its Workdone becomes their total.
- Sheets: Section B + Admin (New Projects), Section E + Admin (R&M).

## What's new in v2.22.0 (database update 032)
- New Projects award: LOA Ref No. and LOA Date for each of the two awards - Services (building works) and Material Supply. Entered by Section A. The Services LOA prints on the Running / Final / Retention / Advance sheets and the Material Supply LOA on the Material IPC.

## What's new in v2.23.0
- Payment stages and their amounts are entered by Section A (Inam) or Section C (Abbas) once the project is awarded (and Admin). Section B (Irfan) ticks the stages directly on the Running / Final bill; the Workdone Amount fills by itself. No database update.

## What's new in v2.23.1
- The Excel download of material bills is removed (project Bills tab and Advances > Material). The material statement stays on screen, and the Material IPC downloads as PDF.

## What's new in v2.24.0 (database update 033)
- IPC: the Issue Date is today's date unless one is typed on the sheet.
- Material bills: new box Escalation (this bill) beside De-Escalation (this bill). The Material IPC shows both for this bill and, automatically, the totals of the previous bills.

## What's new in v2.25.0 (database update 034)
- The 13 standard payment stages are in every New Project (added to all existing projects that had no stages, and to new projects by themselves). Section A / C reword them, type the amounts and add more.
- The stage tick list shows on every Running / Final bill; a note explains when the stages have no amounts yet.

## What's new in v2.25.1
- Stage amounts stay editable after the stage is billed, until the bill is paid; the bill's Workdone, tax, retention and advance recovery follow the new amount.
- Deleting a bill frees its stages: they no longer count in Billed so far and can be ticked on another bill.

## What's new in v2.26.0 (database update 035)
- R&M head-only projects (Special Projects, Solar R&M, Regional funds): every bill has its own Unit ID, School ID, Campus name and PR No. The campus name is filled from the Campus List when an ID is typed. Shown in the project's bill list, the R&M tracker / reports and the IPC.

## What's new in v2.27.0 (database update 036)
- All earlier separate Special Projects entries are merged under one "Special Projects" head-only project per year, as consultancy bills already paid. Each bill keeps its ERP No., amount, consultant and PR No., and the old entry's name becomes the bill's Campus. The old entries are not deleted, only marked merged (not listed or counted).

## What's new in v2.27.1
- Payment stages and their amounts are entered by Section B (Irfan) and Admin (no longer Section A / C). No database update.

## What's new in v2.28.0 (no database update)
- IPC sheets: the wording of every line, the opening sentence and the payment sentence can be changed on screen, and lines can be added (information only, add to or deduct from the amount payable; place chosen). The PDF prints what is saved; on Running / Final / Retention / Advance sheets the Statement of Account follows.
- LOA No. column (before Region) on the New Projects list and the R&M Projects list, LOA No. on the Project Report, and search by LOA No.
- The same LOA No. cannot be repeated: New Projects (Services or Material Supply LOA of another project) and R&M projects. The Services and Material LOA of one project may carry the same number.

## What's new in v2.29.0 (database update 037)
- R&M project: PR Amount (with all taxes). It counts in the L.E (and budget consumed) until the project is awarded; then the awarded amount, then the actual.
- R&M Projects list and Excel are in LOA No. order, projects with no LOA No. first; S.No follows that order; PR Amount column.
- An R&M LOA No. does not start with 0: leading zeros are removed on save and from the numbers already entered.

## What's new in v2.30.0 (database update 038)
- R&M project: when more than one Unit ID or School ID is typed, the details of EVERY ID are fetched (campus names joined, last-maintained and establishment years of all IDs). Region stays the first ID's region because dashboards and budget group by it.
- A table under the ID boxes shows each ID with its campus, region, e-compound, years and where it was found; an ID that is not found, or IDs in different regions, are flagged.
- IDs missing from the Campus List are looked up in the OMS school list.
- The same box lists other R&M projects that carry any of the same IDs.
- Any separator works between IDs (&, comma, slash, space).
- Guide: docs/TCF_ERP_v2.30_Complete_User_Guide.pdf

## What's new in v2.31.0 (database update 039)
- R&M project: a "Campuses in this award / PR" table at the top - one line per campus with Budget category, School ID, Unit ID, Amount without tax, Tax Amount. Any number of lines.
- Awarded Amount W/O Tax and Tax Amount are the automatic sum of the lines.
- Budget / L.E / dashboard / reports: an award with several campuses hits each campus's own budget category and region. Before the award the PR Amount is divided equally between the campuses; after the award each campus hits with its own amount + tax; after closing, the actual is shared in proportion to the awarded amounts. Paid is shared the same way.
- Nos: every normal R&M project counts one per Unit ID (Regional heads and Special Projects keep their own rule).
- R&M list: one row per award, "(n campuses)", Nos column, all categories shown; Excel has a second sheet "Campus-wise".
- Guide: docs/TCF_ERP_v2.31_Complete_User_Guide.pdf

## What's new in v2.32.0 (database update 040)
- Solar (solar of a New Project and Solar Only projects): a "Solar contractors" table - one line per contractor with its Awarded Amount; "+ Add contractor". The Solar Awarded Amount is the total.
- Solar bills are for one contractor: the person who adds the bill chooses the contractor. Each contractor has its own Solar Final (New Projects: Solar Final, Solar Final 02; Solar Only: Solar 01 / Solar Final and Solar 01 (C2) / Solar Final (C2)).
- All bills count on the one project (awarded, closing, budget consumed, dashboards). A Solar Only project is Closed when every contractor's Solar Final is paid.
- The solar advance belongs to the first contractor: only its bills recover it.
- The building contractor of New Projects is unchanged.
- Guide: docs/TCF_ERP_v2.32_Complete_User_Guide.pdf

## What's new in v2.33.0 (database update 041)
- R&M Projects list: the Nos column is removed.
- R&M L.E = PR Amount (with all taxes); 0 while no PR Amount is typed; the actual bills once the Final Bill is paid. The awarded amount no longer changes the L.E. Head-only projects (Special / Solar R&M / Regional funds) follow their bills.
- Access check: Section C (receiving) no longer shares Section E's R&M bill details (PR No., Campus, Unit ID, School ID). Boxes a user cannot fill no longer show in a section colour.
- Guide: docs/TCF_ERP_v2.33_Complete_User_Guide.pdf

## What's new in v2.34.0 (database update 042)
- Solar existing schools (Solar Dashboard, part B): the school list has an Awarded column and a Bills column. On an awarded school the receiving person (Abbas) presses "+ Add bill"; afterwards the link shows "Bills (n)".
- The first bill opens a bill project for the school from the school's own entry (name, Unit ID, vendor, awarded amount, budget year). It is listed under Solar Only projects; bills work as on any Solar Only project.
- The school's awarded amount keeps hitting the solar budget (with its Budget Year); the bills of an existing school are not counted a second time.
- Guide: docs/TCF_ERP_v2.34_Complete_User_Guide.pdf

## What's new in v2.34.1 (no database update beyond 042)
- New menu item for every section: SOLAR > "Existing Schools — solar & bills". It opens the list of existing schools directly (awarded schools first), with "+ Add bill" for the person who receives bills and "Bills (n)" for everyone.

## What's new in v2.35.0 (database update 043)
- New Projects > Award: the two LOA dates (Services, Material Supply) are removed; the one Award Date serves both. The LOA Ref Nos stay. Sheets (Statement / IPC) print the Award Date as the LOA date. A project that only had an LOA date keeps it as its Award Date.
- Calculator in every amount box: type a sum (2400000+360000, 1250000*5%, (800000-50000)/2, or start with =) and the answer is filled in when you leave the box or press Enter. Clicking back into the box shows the sum again.
- Guide: docs/TCF_ERP_v2.35_Complete_User_Guide.pdf

## What's new in v2.36.0 (no database update)
- R&M has two L.E pages: "L.E — by Unit ID" (the existing one; the Nos columns now say "Unit IDs") and "L.E — by No. of Projects" (every project counts 1; Awarded, Closed and Remaining Nos, average cost of the remaining and contingency follow that count). Amounts are the same on both.
- The rule "the same LOA No. cannot be repeated" is removed in New Projects and in R&M. An LOA No. may be used on more than one project.
- Guide: docs/TCF_ERP_v2.36_Complete_User_Guide.pdf

## What's new in v2.37.0 (no database update)
- Contractor List: every name used in New Projects, Solar and R&M is in the list (missing ones are added when the page is opened); new columns Times used / Used in; filters Not used anywhere / No email yet; Excel download.
- "Names that look alike" section at the top of the Contractor List, with the reason for each group. Nothing is changed automatically.
- Guide: docs/TCF_ERP_v2.37_Complete_User_Guide.pdf

## What's new in v2.38.0 (no database update)
- Contractor names: "M/S" is removed from the front of every name everywhere (projects, bills, solar, R&M, Contractor List). Agreed spellings applied everywhere: M.S & Brothers Contractors Pvt Ltd, Indus Clean Energy, Hasnain Techno. This runs on Settings > Run updates and each time the Contractor List is opened, so it also tidies names typed later.
- Contractor List > Edit: changing a name now corrects it everywhere it is used; if the new name is already in the list the two lines become one.
- Full screen button on the dashboards, bill trackers, L.E pages, Budget and Reports.
- Management: the four dashboards, the bill trackers and the two R&M L.E pages.
- Guide: docs/TCF_ERP_v2.38_Complete_User_Guide.pdf

## What's new in v2.39.0 (database update 044)
- New Projects: the Submitted Budget is the project's TOTAL budget. Where it is typed, it is used as the budget everywhere (dashboard Construction Budget / Budget Submitted, Budget -> Award variance, Budget Rs/SFT, reports, project report, accrual). Where it is blank, the budget is Building + Tax + Consultancy as before. The project page shows both.
- Guide: docs/TCF_ERP_v2.39_Complete_User_Guide.pdf

## What's new in v2.40.0 (no new database update beyond 044)
- School Building R&M: Letter of Award (LOA). R&M project > "Letter of Award (LOA)". Filled from the project (LOA / PR, contractor, campuses, amounts, previous history), every box can be changed on screen, downloaded as PDF. Section D and Admin edit; other sections can read and download. The wording, SME / APM names and signatories can be saved as the standard for new LOAs.
- "ERP No." is now called "Engineering Ref Code" everywhere, and it prints on every Certificate of Payment and Statement of Account.
- Statement of Account of a project with two LOAs: shows the second LOA (Material Supply) awarded amount, paid to date, paid % and LOA number.
- Guide: docs/TCF_ERP_v2.40_Complete_User_Guide.pdf

## What's new in v2.40.1 (no database update)
- R&M Letter of Award PDF now follows the printed TCF LOA format: boxed heading on every page (logo, SME / APM / region, title, LOA / PR / budget boxes), boxed Award Summary with each Unit ID in its own box, dates as dd/mm/yyyy, signature spaces in their fixed places (Manager Procurement, DM - R & M, SMCB, SPM / SME/HOC, VP Engineering), boxed Previous History, "Page 1 of 2" at the foot.

## What's new in v2.40.2 (no database update)
- R&M Letter of Award: one LOA per LOA No. Every R&M project of the same year that carries the same LOA No. is on the one letter - the Award Summary lists all their campuses with their amounts and a total; the PR Refs are joined. The letter opens from any of those projects and is the same letter.

## What's new in v2.41.0 (database update 045)
- R&M maintenance history loaded from the Maintenance Status sheet (1,481 jobs / 2,231 unit lines, 2022-23 to 2026-27). Campus List shows a campus's past jobs on search; Admin can upload a newer sheet there (it replaces the history).
- Letter of Award: Previous History comes from that sheet - the latest finished Regular maintenance of the campus before this year: Last Maintained (year), Last Contractor and Cost (amount paid). None on record = "No Work in last 3 Years / Nil / Nil". Area and Location also come from the sheet (Area, Local Name).
- Letter of Award: the MQI Category is the Budget Category.

## What's new in v2.42.0 (no database update)
- Letter of Award: a Remarks line in the Previous History box, after Cost Expense. Blank until typed on the LOA page.
- Letter of Award: signatories follow the LOA amount (total with tax of all campuses on the letter) - up to 800,000 the VP Engineering is the last signature; 800,001 to 5,000,000 the COO is added; above 5,000,000 the COO and the CEO are added. The Signatories box can still be changed by hand on any LOA; a changed box is kept as typed.

## What's new in v2.43.0 (no database update)
- Letter of Award: School Category column (Primary / Secondary / Higher Secondary / EL) after Campus Name in the Award Summary, from the school list (OMS; Campus List as fallback). Editable per row.
- Letter of Award: MQI Category is a dropdown - Good, Poor, Excellent, Average. It no longer copies the Budget Category; it starts with the campus's "MQI Overall" from the Campus List when there is one.
- Letter of Award: Remarks is a wide multi-line box on the LOA page, and its box on the PDF grows with the wording.

## What's new in v2.43.1 (no database update)
- Letter of Award PDF: long wording without spaces (e.g. in Remarks) stays inside its box - every box now grows exactly with the lines printed. A Remarks of several lines is left-aligned.
- Letter of Award PDF: Award Summary column widths follow the wording - a column with longer text gets more room; the table always fills the page width.

## What's new in v2.43.2 (no database update)
- Letter of Award page: the "Also make this ... the standard for every new LOA" tick box is removed.
- Letter of Award: Contractor E-Mail comes from the Contractor list by itself - also when the name is written a little differently (dots, spaces, capitals, Pvt Ltd). If the list has no email for the contractor, the page says so, with a link to add it.

## What's new in v2.44.0 (no database update)
- Contractor List: Section D (Naveed, R&M project details) can open it from the School Building R&M menu and add or edit names, types, emails and phones. Deleting stays with Admin.
- Letter of Award: Section D already edits and downloads the LOA; the "no email" notice now gives Section D the link to the Contractor List too.

## What's new in v2.45.0 (database update 046)
- New Projects: Escalation Bills (ESC 01, ESC 02 ...), entered like running bills: tax %, advance recovery %, retention held, Statement of Account and IPC (its own series), ERP number NP-EB. Counted inside the Building award.
- Each award is matched with its own bills: Building Award + Provincial Tax = running, escalation and final bills; Material Supply Awarded = material bills; Expected Cost of OFM Steel = OFM bills.
- Project → Bills tab: "Award and its bills" table — awarded, billed, balance and % used for each award; red when bills go above the award. Earlier lump-sum payments (Paid till June / July–August 2026) on their own line.
- Reports (Project Report, Flagged, Year Closing, Closing report): Material supply and OFM steel shown as separate parts; the Material Supply award is now included in the total awarded.

## What's new in v2.46.0 (database update 047)
- New Projects: **BPR No.** on every project (Details → General, entered by Section A / Admin). Shown as a column on the Projects list, searchable, in the CSV export and in the Project Report heading.
- Counts by **No. of Requisition**, not by project (one project can carry more than one requisition, e.g. Partnership 1P+1S): Projects list footer, Project Report (all projects), Flagged projects, On-going / Closing report, Fiscal Year Closing, Year-End Accrual, and the dashboard saving cards. The New Projects dashboard already counted requisitions.

## What's new in v2.47.0 (database update 048)
- New Projects **not closed**: "Paid till 31 Aug 2026" in four parts — Services (contractor), Material Supply, OFM, Consultancy — typed by Section B (Irfan) on the project (Details → Closing & opening payments), each shown against its own award (Services = Building award + Provincial Tax; Material Supply = Material Supply Awarded; OFM = Expected Cost of OFM Steel; Consultancy = consultancy award) with the bills already in the ERP and the balance; red when above the award.
- On projects not closed, the old Paid Till June / Jul–Aug 2026 amounts no longer count anywhere (dashboard, actual cost, paid, budget consumed, reports, accrual, payments). Closed projects keep them as before.
- Statement of Account / IPC of running and final bills: first line "Paid till 31 Aug 2026" with the Services amount, counted in "Amount paid upto last running bill"; every later bill adds on top. Material IPC: the Material Supply amount is in the previous payments.

## What's new in v2.48.0 (database update 049)
- New Projects not closed: the opening is now **Paid till 30 Sep 2026** (setting `np_opening_date`), in the same four parts (Services, Material Supply, OFM, Consultancy).
- On the same section Irfan also types the **mobilization advance issued** and **recovered till 30 Sep 2026**; the balance is recovered automatically from the new bills (Advance Recovery % on each bill, the Final bill takes the rest). **Retention held till 30 Sep 2026** is typed in the same section.
- Work done before the ERP = services paid + retention held + advance recovered. It counts in the actual cost, in "Award and its bills" and in the Statement of Account / IPC opening line (with its retention and advance columns), so RB 01 onwards follow on correctly.

## What's new in v2.49.0 (database update 050)
- New Projects not closed: services before the ERP are entered as **Workdone till 30 Sep 2026 (without tax)** with its **Tax %**. The ERP works out the tax, the retention (5% of the workdone) and the services paid = workdone + tax − retention − advance recovered. The separate "Retention held" box is not used on these projects.
- Material Supply, OFM and Consultancy stay as amounts paid till 30 Sep 2026. Mobilization advance issued / recovered till 30 Sep stays as in v2.48 (balance recovered from the new bills).
- Statement of Account / IPC opening line: workdone, tax, retention, advance and amount paid, like a bill. Retention hold, actual cost, award table, paid and budget consumed follow the same figures.

## What's new in v2.50.0 (database update 051)
- New Projects not closed: **Material Supply, OFM and Consultancy** before the ERP are also entered as **Workdone till 30 Sep 2026 (without tax)** with their own **Tax %**; the ERP shows each amount with tax (no retention on these). That amount counts against its own award, in paid, actual cost, budget consumed, accrual and reports; the Material IPC takes the material workdone + tax as previous payment.

## What's new in v2.51.0 (database update 052)
- New Projects not closed: **Material Supply till 30 Sep 2026** is entered like a material bill — GRN, De-Escalation, Escalation, Invoice Amount Material, Invoice Amount Transportation, GST %, Adj. of Escalation / Savings, GST withheld %, Tax % on material + GST, Tax % on transportation — plus **Material advance issued / recovered till 30 Sep** (balance recovered from the new material bills). The ERP works out GST, invoice with GST, amount payable, GST withheld, the taxes and the net, the same way as on a material bill.
- The invoice with GST counts against Material Supply Awarded, in paid, actual cost and reports; the Material IPC takes it (with escalation, de-escalation, advance and adjustment) as the previous bills.
- The simple "Material workdone + Tax %" boxes of v2.50 are replaced by this.

## What's new in v2.51.1 (no database update)
- Statement of Account (running / final bills): the **mobilization advance paid** is now its own first line (+), and the recoveries stay as deductions, so the advance column nets to the balance still to recover and is **0 once fully recovered**. "Total Amount payable" and "Amount paid upto last running bill" both include the advance, so the amount payable of the bill does not change and the total value of the project is no longer reduced by the advance. The IPC is unchanged.

## What's new in v2.52.0 (no database update)
- Statement of Account: the **Opening** line (work before the ERP) now deducts **PRA / sales tax withheld** and **withholding tax** at the project rates, like every bill; the mobilization advance line uses the advance sheet's withholding rate (if any).
- Statement of Account can be **edited** on the sheet page (Section B / Admin): every line (advance, opening, each bill) — date, R.B. #, invoice #, work done, tax, retention, advance, adjustment, tax withheld, withholding tax — and the wording of A–H. Amount payable, net, totals, A–H and the PDF follow the figures typed; changed boxes are marked; "Remove all changes" brings the ERP figures back. Changes are kept with each bill; figures of a paid bill stay locked (wording can still change). The IPC is unchanged.

## What's new in v2.52.1 (no database update)
- IPC / Certificate of Payment PDF: the **Bill** line with the stages now runs across the full page width (under Project / Subject / Contractor). If a bill has many stages the PDF makes fonts and spacing smaller by itself, so the whole IPC with all signatures stays on **one A4 page**.

## What's new in v2.53.0 (no database update)
- IPC / Certificate of Payment is editable on the sheet page (all kinds: running, final, escalation, retention, material, mobilization advance, R&M): every header value (Engineering Ref Code, Unit I.D with the RB no., LOA no./date, Issue and Valuation dates ...), Project (two lines), Subject, **Bill (bill no. / stage names, long text)**, Contractor, the box on the right, the six signatures and **the figure of every line**. Running/final/material/R&M: totals, Amount Payable, the words and the box follow a changed figure unless typed too. Print only - the bill amounts in the ERP do not change. Changed boxes turn orange; "Remove all changes on this IPC" goes back to the ERP. Paid bills: figures locked, wording can change. Kept per bill in the bill sheet doc (ipc_head, ipc_txt, ipc_amt, ipc_side, ipc_signs).

## What's new in v2.53.1 (no database update)
- Sheet page of a running / final bill: ticking or unticking a stage writes the stage names straight into the IPC **Bill** box (still editable). If the Bill text is just the ticked stage names it stays automatic (not saved as own wording).
- **Valuation Date (Q.S)** removed from all IPCs and from the bill sheet boxes.

## What's new in v2.54.0 (database update 053)
- R&M projects: **Status** can be set by hand by Section D (Naveed) and Admin - Not Awarded, Awarded, In Progress, Closed, On Hold, Cancelled. Blank = automatic (from the award and bills). The status set by hand shows everywhere (R&M Projects list and filter, dashboard counts, exports); the project page also shows the automatic status. New column maint_projects.status_manual; v_maint_projects has status (shown) and status_auto.

## What's new in v2.55.0 (no database update)
- Statement of Account (running / final / escalation bills): **Remove line** tick box on every line except the bill's own line (advance paid, opening, earlier bills) - takes the whole line off the statement and the IPC; untick to bring it back. Section B (Irfan) and Admin.
- **IPC follows the Statement of Account**: whatever is changed or removed on the statement (work done, sales tax, retention, advance paid / recovered, adjustment) is carried into the IPC - value of work done, tax, retention, mobilization advance, amount paid up to last requisition and Amount Payable are the same on both (checked on all 61 test bills).
- Statement edit: a worked-out figure (sales tax withheld, withholding tax) keeps following the work done / tax when it is not typed; an empty box goes back to the ERP figure.

## What's new in v2.56.0 (no database update)
- Statement of Account table on the sheet page: point at a row and **+** / **−** buttons appear (first column). **+** adds a new row below (above the bill's own line when pressed on it) - type Date, R.B. #, Invoice #, work done, tax, retention, advance, adjustment (tax withheld / WHT work out unless typed) and Save sheet. **−** deletes the row at once (asks first): a row added by hand is deleted for good; an ERP row (advance paid, opening, earlier bill) is taken off and can be brought back with ↺. The bill's own row cannot be deleted.
- Added and deleted rows **carry forward**: they are kept on the project and show on the sheet where they were made and on every later bill's sheet (not on earlier bills). Statement A-H, both PDFs and the IPC (work done, tax, retention, advance, amount paid up to last requisition, Amount Payable) follow. Section B (Irfan) and Admin. Replaces the v2.55 "Remove line" tick.

## What's new in v2.57.0 (no database update)
- R&M IPC (as the paper Maintenance Payment Certificate): breakup table in the middle - Civil, External Development (shown when used), Electrical, Plumbing - Amount / SRB / With SRB to date, total; the SRB working printed at the bottom; previous bills listed one by one under Deduction; optional top line (e.g. Accrual Booked 25-26). New "External Development - this bill" box.
- R&M sheet page: "Breakup on the IPC" table - SRB of each part can be typed (orange = changed); project setting "SRB working on the IPC": amount x SRB % or amount x SRB/(100+SRB) (8/108). The bill's Tax amount in the ERP follows the IPC (kept: bill page shows "as the IPC").
- R&M sheet page: "Bill status" - Section E (Ammad) once Section C has received the bill at HO, and Admin: In Process with Finance (submission date), Paid (payment date + amount paid; payment email as usual), or back to not submitted.
- New Projects material bills: Statement of Account (PDF, landscape) - material advance paid, opening material memo, every material bill: Material, Transportation, GST, Invoice with GST, Material Advance, Esc./Savings, Amount Payable, GST withheld, Tax on material + GST, Tax on transportation, Net; A-I summary; editable like services (figures, wording, + / - rows carried forward; project doc keys mst_rows_add / mst_rows_del). The Material IPC follows it.

## What's new in v2.58.1 (no database update)
- R&M L.E - by No. of Projects: Awarded / Closed / Remaining Nos count **awarded projects** - one award (PR / LOA) = 1 per budget head, however many campus lines or Unit IDs it was entered with (e.g. one line per Unit ID no longer counts 3). A second award on the same campus is a new project and counts again. Projects with no award yet (e.g. On Hold) are not counted. Columns "(Projects)".
- R&M L.E - by Unit ID: every Unit ID of each awarded project counts 1 (each ID once within the project, even on several lines); a project with no Unit ID typed takes the units of its campus from the Campus List (data_json "Unit ID").
- Both pages: new column Awarded Avg Cost (per project / per Unit ID); fix: Latest Estimate sum; "Awarded projects counted" list (click to open) at the bottom to check each project.
- Checked with the live FY 2026-27 export: Engineering 115 projects (117 less 2 On Hold without award), 181 Unit IDs.

## What's new in v2.58.2 (no database update)
- Project Report (one project): new "Project cost - stage by stage" table at the top - Donor pitched, Budget submitted, Engineering estimate, Awarded, Actual - with covered area (Sft), amount, Rs per Sft, change vs previous stage and vs Donor; open projects show "Actual to date - in progress" and % of award done.
- Project Report -> "Cost by stage summary" (FY or All years): three tables - By fiscal year, Flagship vs Partnership, Primary vs Secondary (from Unit Configuration) - with Projects, Covered Sft, Avg Sft / project, and for each stage Rs per Sft plus total cost (Rs million); Donor -> last change.
- Point at a figure for the working (projects, total cost, average cost per project, amount / area); click a figure for the list of projects behind it (total and average cost per project); Excel download with a Summary sheet and a Projects sheet.

## What's new in v2.59.0 (database update 054 - Settings -> Run updates)
- R&M revised budget FY 2026-27 (management 5% overall cut) loaded by update 054: budget heads keep Original Nos / Original budget and "5% cut applied?" (Yes / No); Nos / amount become the Revised figures. Original 871 Nos / 1,389,109,498 -> Revised 800 Nos / 1,319,654,025. Good Category revised = 202,650,000 + rounding balance 894,527 = 203,544,527. Regions, Dangerous Buildings and GP heads not cut.
- L.E (by Unit ID and by No. of Projects, and Excel): new columns Original Nos, Original Budget, 5% Cut Applied?; Budgeted Nos / Approved Budget shown as Revised Nos / Revised Budget; Balance, Remaining Nos, Avg Cost (Remaining) and Contingency on the revised budget; note with original -> revised totals; grand total card "Revised Budget". A year with no original loaded shows the old columns.
- Budget Entry (School Building R&M): boxes for Original Nos, Original budget and 5% cut applied? next to Revised Nos / Avg cost / Revised budget; Save all saves them (audit logged).

## What's new in v2.59.1 (no database update)
- Bills by category and stage, for all four sections (app/pages/bill_breakup.inc.php): Combined Bill Tracker - "Details" button on each section row; each section's own tracker shows its breakup near the top.
- Two tables per section - New Projects: bill category + build year; Solar: bill category + new project / existing school; R&M: bill category + budget category; Opex: claim head + person. Columns: Received, In Queue at HO, With Accounts, In Finance (R&M: Section C / Section E noted), Total in hand, Returned by Finance, Paid this FY - each with Nos and value.
- Click a number: list of the bills behind it (bill, category, project / campus, PR / LOA, contractor, stage, amount, working days waiting), each linked to the bill and the project.

## What's new in v2.60.0 (database update 055 - Settings -> Run updates)
- New Projects (not closed): project -> Bills tab -> "Update last payment status" (Admin, Section B). Page np_lastpay with four tabs:
  - Services / Material: upload the Excel Statement of Account / Material Statement (same layout as the ERP statement; blank template downloadable from the page, stored in app/templates). The file is only read and deleted - never kept.
  - The ERP finds the table (R.B. # + Value of work done / Material + Transportation), reads every bill line (RB 01.., ESC.., FINAL / MRB 01..), the "Mob. Advance" / "Mat. Advance" paid line and an "Opening" line, and the header (serial no., unit, tax name, tax %, WHT %, tax withheld %, paid up to).
  - Check screen: each bill worked out the ERP way with differences in red, new vs existing ERP bills, ERP bills in hand renumbered after the last paid bill (e.g. RB 01 -> RB 05), the old opening (Paid till 30 Sep) to remove, payment date per bill (default = Paid up to), effect on the project (work done, tax, retention, advance recovered / balance, award balance, last bill paid, next bill no.), warnings.
  - Apply: backup first; bills saved as Paid (new or updated), advance paid, adjustments and own WHT / tax-withheld rates on the bill sheets, project statement rates; advance recovery recalculated; audit log. No payment emails for these bills.
  - OFM / Consultancy: list + "Add a paid bill" (normal bill form).
- Update 055: bills tax_pct, recovery_pct and material rates kept with 9 decimals so the bills give exactly the statement figures.

## What's new in v2.60.1 (no database update; includes 055 from v2.60.0)
Update last payment status — checked end to end and made safer:
- Bills are matched by invoice # first (at any number), then by number + same amount when an invoice # is missing; two different invoice #s are never the same bill. An ERP bill in hand that is really a later bill moves to its right number; ERP bills in hand not on the statement keep their order after the last paid bill.
- An ERP bill already Paid must be on the statement (else the file is stopped with a message); a paid bill's amounts can be changed only by Admin.
- Final bill: the ERP recovers the rest of the advance — shown in red when the statement's figure differs. Advance paid in several lines is added up; a different advance amount is warned.
- A blank date in the file never wipes the ERP's date; lines added on the IPC stay counted once; per-bill withholding rates reset when equal to the project's; payment stages un-ticked when the statement's work done differs.
- "Opening" line shown on the Check screen; adjustments on it stopped; opening tax % stored correctly.
- Statement heading tax % follows the statement. Closed / Pitchlist projects blocked. The Check screen is tied to the file read (a second tab cannot mix files). Advance recovery is worked out inside the same save (all or nothing).
- Dates like 30/09/25 read day-first; "Rs." amounts and "1%" read correctly; the file must name its project (Serial No. or Unit I.D).

## What's new in v2.60.2 (no database update)
Update last payment status — correct, save a draft, re-upload:
- Check screen buttons: **Correct the figures**, **Re-upload the file**, **Save as draft** (with or without corrections), **Apply**, Undo corrections, Close without saving.
- Correct screen: advance paid and date, paid up to, tax name, tax %, withholding tax %, tax withheld %; every line (R.B. #, invoice #, date, work done, tax, advance deducted, adj. deducted / material lines: material, transportation, GST, advance, adj., GST withheld, taxes); Delete a line; 3 empty lines to add bills. Everything is worked out again (lp_correct + lp_classify); the file's own retention / payable checks are kept only for lines not changed.
- Draft: only the figures read (a few KB of text in bill_docs, entity np_lpdraft, per project and part) with corrections and payment dates — never the Excel file. Upload page shows the saved draft (who / when / with corrections) with Open / Delete; Apply removes it. Audit log records save / delete.
- Paid ERP bills: a tax change also needs Admin (as a work done change).

## What's new in v2.60.3 (no database update)
Update last payment status — bills paid together:
- One statement line for several bills paid together (R.B. # "RB 03 & 04", "RB 03, 04", "RB 3+4", "RB 05-07", "RB 05 to 07", also ESC / MRB) is no longer an error: saved as ONE bill numbered with the last number, its ref shows them all (e.g. "RB 02 & 03", "RB 05-07"); the next ERP bill continues after the last number. An ERP bill in hand inside that range becomes that bill; a bill already paid in the ERP on its own inside the range is stopped with a message.
- The same R.B. # on several lines (a bill paid in parts) is no longer an error: added together into one bill (invoice #s joined, earliest date) with a note on the Check screen.

## What's new in v2.60.4 (no database update)
- Section B (Irfan) can delete any New Projects bill (Running, Escalation, Final, Material, OFM, Consultancy, Retention — not Solar), also when it is submitted or paid (e.g. a wrong bill from a statement upload). A paid bill asks for a clear confirmation. Audit logged.
- Deleting a bill now also recalculates the advance recovery and the material lines, and removes the bill's Statement / IPC edits.
- Confirmed: several bills paid together ("MRB 01 & 02", ranges) and a bill paid in parts work on the Material Statement the same as on the services statement.

## What's new in v2.61.0 (database update 056 - Settings -> Run updates)
- New Projects bills tab: "Upload Statement of Account (Excel)" on the Running Bills section and "Upload Material Statement (Excel)" on the Material Bills section (same page as Update last payment status).
- New Projects team: Section C (Abbas) and Section E (Ammad) also have every Section B (Irfan) right on New Projects — project fields, bills, material bills, advances, payment stages, Statement / IPC sheets, Update last payment status, deleting bills, Excel downloads B may take. Their own rights stay. Users & Access: "New Projects — also work as Section B (Irfan)" tick boxes (setting np_b_roles; default Section C + E by update 056). Solar, R&M and Opex rights unchanged.
- Departmental Opex: several claims of one person, head and month (also several on one day) — the one-claim-per-month rule is removed; each claim has Claim date and Claim details (entered with the claim; the date must be in the chosen month). Claims grid lists the claims of a month one under the other (hover = date and details); Excel has both columns.
- Solar: one installation can feed other campuses. Existing school (Solar → Existing Schools → edit a solarized school): "This solar also feeds" — tick the other campuses of its e-compound. New Projects solar section: tick campuses of its e-compound or type Unit IDs. A fed campus counts as covered on the Solar Dashboard part B and in the E-Compound totals ("Fed by solar of …"); cost, bills and budget stay with the installation. Existing Schools list filter "Fed by another campus's solar".

## What's new in v2.62.0 (database update 057 - Settings -> Run updates)
- Update last payment status reads the team's own Excel statements (this was the upload error): services statement with "M.A" advance line, SRB / PRA column, "Mobilization Advance 10% & Deduction 20%", SRB 20% withheld and Tax 8% after Amount Payable; Material LOA statement with GRN, De-Escalation, Net after De-Escalation, Invoice Amount Material / Transportation, GST 18%, GST 100%, Tax 4.5% / 5.5% (the ERP finds which tax is on transportation and which on material + GST). Tax name (SRB / PRA …) taken from the tax column. Template lines not filled yet are skipped.
- OFM steel (steel bought by TCF): the "STEEL PROCUREMENT" table under the services statement is read — BOQ requirement (M.Tons) goes on the project, each purchase becomes an OFM bill (P.R date, requisition no., vendor, quantity, amount, P.O #, W.H #; payment date typed on the Check screen, blank = not paid yet), matched with existing OFM bills by requisition no. or P.O #. OFM bill form has P.R Date, PR No., Quantity (M.Tons), P.O #, W.H #. Project Bills tab: "OFM steel — procurement" table with total and balance requirement.
- OFM deducted from the services contract (some projects): project Award tick "OFM steel deducted from the services contract". Running / escalation / final bills then have "Less: OFM steel cut from this bill" — after tax, like the advance (Amount payable = work done + tax − retention − advance − OFM steel − adj.; withholding tax on that payable). Shown on the Statement of Account (column + line iv) and on the IPC (line IV), read from an "OFM Steel" column of the statement. Project cost (BPR): the steel counts once, as OFM cost — actual construction / total / per-sft and paid value leave the cut steel out of services.
- New upload template = the team's layouts: sheet "Statement of Account" (services + OFM Steel column + Steel Procurement table) and "Material Statement" (Material LOA), rates as yellow cells, formulas work out like the ERP.

## What's new in v2.62.1 (database update 058 - Settings -> Run updates)
- R&M L.E "Closed Nos" stayed 0: a status typed by hand (e.g. "Awarded") was holding back projects whose Final Bill is paid. Now a paid Final Bill always makes the project Closed; a status by hand shows only when it is further on than the automatic one (Not Awarded -> Awarded -> In Progress -> Closed), On Hold / Cancelled by hand still show. A project Closed by hand that has bills: its bills are its actual cost (Closed Actual, L.E). The status typed by hand stays saved; the project page says when the automatic status is shown instead.

## What's new in v2.63.2 (database update 060 - Settings -> Run updates)
- One-time fix: the statement upload of 06-Nov-2026 saved 06-Nov-2026 as the payment date of every bill (the statements had no payment dates). Those bills now get their invoice date as the payment date, so each payment falls in its right fiscal year (on the 06-Nov data: 447 bills; FY 2025-26 = 250 bills Rs 937.6M moved out of FY 2026-27). Only bills with payment date 06-Nov-2026 that the audit log shows came from the upload, with an invoice date between 01-Jul-2023 and 06-Nov-2026; bills without / with a wrong invoice date stay for the team. Every change is in the Audit Log ("payment_date (fix 060: = invoice date)").

## What's new in v2.63.1 (database update 059 - Settings -> Run updates)
- R&M L.E: a project now counts as Closed when its Final Bill is With Accounts or In Process with Finance (with its amount typed) or Paid — not only when paid. Its bills are then its actual cost (Closed Actual) and replace the PR amount in the L.E. A Final Bill at Finance with amount 0 does not close the project until Section E types the work done. (View v_maint_projects: new final_closed; final_paid kept.)

## What's new in v2.63.0 (no database update)
- New Projects → Project Report (Year-wise) (page np_report; also for the Management login): choose fiscal years (Build year), which projects (all / awarded / closed only like-for-like / not yet awarded), filters (region, programme, unit config, contractor), detail level (summary per year, by region / programme / unit config / contractor, project-wise grouped by region), cost stages (Donor Pitched, Engineering Estimate, Awarded, Closing actual, Paid to date, Retention held) and extras (variance % between stages on projects having both figures, per sft, No. of projects, area, bar chart, amounts in millions, years one under the other or side by side). Click a year / group to open its detail. Excel download (Admin, Management, New Projects team), Print / PDF. Options can be saved as a named view (e.g. "COO view", setting np_report_views) — Admin can delete views.

## What's new in v2.64.0 (database update 061 - Settings -> Run updates)
- New Projects bills — several P.O's on one bill: Running, Escalation, Final, Retention and Material bills have a "P.O's of this bill" table on the bill page (P.O #, date, amount; Section B / New Projects team and Admin; locked once paid). All P.O's of the bill print on the IPC header (P.O #) and in the box on the right of the Statement of Account; the Statement also lists the P.O's of every bill on it (table "P.O's of the bills"). A bill with no P.O lines still shows the project P.O # typed on the sheet page. Table bill_po.
- Material bills — material lines instead of the stages (stipulation): "Material supplied with this bill" on the material bill page (description, quantity, unit, rate, amount = quantity x rate unless typed; Section B). The Material IPC prints them as a table under "Bill"; the Material Statement lists the lines of all material bills up to that one. The "Bill — bill no. / stages" box is hidden on material sheets. A red note shows when the lines do not add up to the bill's material invoice amount (check only). Table bill_mat_items. Services bills keep the stages.
- Contract additions — Additional Work / Escalation / CRF (sheet page of Running / Escalation / Final / Retention bills = Services contract; Material bills = Material Supply contract): type, ref #, date, description, amount (services: without PRA/SRB, the tax is added at the project rate). Revised contract = original + additions, printed on the IPC section A (original, each addition, revised, tax, revised total) and on the Statement (box: original / additions / revised awarded, remaining and % on the revised; table of the additions). An addition shows on the bill it was added on, every later bill, and every bill not yet paid — a paid earlier bill keeps its certificate. Non-admin cannot change an addition already shown on a paid bill. The project Bills tab "Award and its bills" uses the revised award. Dashboards, reports, variances and v_project_financials still use the original award. Table np_contract_adds.
- Escalation bills — full history: the Statement of Account and IPC of an Escalation bill now show the opening, the mobilization advance, every running / final bill processed before it (entered before it or invoiced on / before its date; empty bills left out), the earlier escalation bills and this bill — so paid up to last requisition, retention, advance and work done are the project's real figures. The IPC adds two information lines (escalation billed to date; this escalation bill). Tick "Add this escalation bill to the contract" to add it as an Escalation contract addition. The bill's own amount payable is unchanged (checked on all 585 bills of the 21 Nov 2026 backup: 0 differences).
- Fix: on the sheet page a half-rupee figure (e.g. 134,187.50 shown as 134,188) was saved as a figure "changed here" on every save; now a difference of up to Re 0.50 is not a change.
- PDFs: the small tables (P.O's, contract additions, material supplied) print under the Statement table, on the same page when there is room; the IPC stays on one A4 page.

## What's new in v2.64.1 (database update 062 - Settings -> Run updates)
- New Projects rights: Section B (Irfan) write rights are Irfan + Admin only again. Update 062 empties the setting np_b_roles (it was 'section_c,section_e' since v2.61.0; recorded in the Audit Log). Abbas (C) keeps his own rights (adds every bill, HO receiving, handover); Ammad (E) keeps R&M bills and Opex. Abbas and Ammad no longer open New Projects Statement / IPC sheets, the statement upload, P.O / material lines or contract additions, and no longer edit Irfan's bill fields or delete paid bills. Admin can tick them again in Users & Access ("New Projects — also work as Section B").
- Consultancy bills: besides the 6 standard ones (once each per project), "Architectural Works" and "Other consultancy" (name typed, e.g. MEP Design) can be added as many times as needed (seq 7 on; the name is the bill ref; a repeat gets " 02", " 03" ...). Added by Abbas (C) / Admin like every bill; the name of an extra consultancy bill can be changed on its bill page (not to a name already used on the project). The Consultancy Bills "+ Add" button no longer disappears after the 6 standard ones. Report label: "Consultancy (design, BBS, survey, soil, architectural, other)".

## What's new in v2.65.0 (database update 063 - Settings -> Run updates)
- SRB / PRA sales tax calculation (app/lib/SalesTax.php) on contractor bills: New Projects Running / Escalation / Final (Section B + Admin) and R&M Running / Final (Section E + Admin). A "Sales tax (SRB / PRA)" box on the bill page: Tax authority (SRB / PRA / Not applicable; default = last bill of the project, else the region lists in Settings, else the Contractor List), Contractor registration (Registered / Unregistered; default from the Contractor List), Calculation method (suggested: registered -> Straight, unregistered -> Reverse; a change by hand goes to the Audit Log as "sales_tax_method (changed by hand)"), Amount (Basic for Straight, Gross for Reverse), worked out live: rate, basic, tax, gross, share withheld by TCF. Straight: tax = basic x rate. Reverse: tax = gross x rate/(1+rate), basic = gross - tax. The bill keeps basic in workdone_amount, rate in tax_pct, tax in tax_amount — retention, advance, withholding tax, reports unchanged. Stages ticked (New Projects) are basic amounts: the method becomes Straight. R&M: the IPC uses the bill's rate on the basic amount (no 8/108 on top); the Civil / Electrical / Plumbing split no longer changes the Workdone of such a bill.
- Each bill keeps its own treatment (bills/maint_bills: st_auth, st_reg, st_method, st_rate, st_gross, st_wh_pct, st_suggested, st_ok_by, st_ok_at): a later change of rates, withheld shares or contractor status applies to new bills only. Bills entered before keep the old way (Workdone x Tax %) unless "Use the SRB / PRA calculation" is ticked on them; a new bill (no amount yet) uses it by default; only Admin can switch it off once used.
- Admin approval: every saved treatment (and every later change) waits for Admin — bill page "Approve the sales tax treatment" or the new page All Sections -> Sales Tax Approvals (tick and approve). Until then the IPC, Statement and Sales Tax Sheet PDFs of that bill are refused for non-Admin users (preview still shown, with a notice).
- Certificates: New Projects IPC / Statement and R&M IPC print the treatment of the bill (authority, rate, registration, method, basic + tax = gross, withheld share and amount); the Statement's "tax withheld" line uses the bill's withheld share; the work-done tax label shows the real rate. New PDF "Sales Tax Calculation Sheet" per bill (bill_doc pdf=tax).
- Settings (Admin): st_rate_srb 8, st_rate_pra 16; % of the tax withheld by TCF: st_wh_srb_reg 20 (1/5), st_wh_srb_unreg 100, st_wh_pra_reg 100, st_wh_pra_unreg 100, st_wh_pra_company 0 (PRA-registered active-taxpayer companies); st_regions_srb / _pra / _na (regions North, North-west and Central mix provinces, so they are chosen on the bill). Contractor List: "Sales tax registration (SRB / PRA)" and "PRA: active-taxpayer company?".
- Checked on the 21 Nov 2026 backup: all 585 New Projects and 49 R&M certificates give the same amounts as before.

## What's new in v2.65.1 (database update 064 - Settings -> Run updates)
- Fix (Material IPC vs Material Statement, e.g. Unit 6576 MRB 02: IPC 5,470,280 / payable 1,751,259 vs Statement 5,459,698 / 1,740,677): a figure typed on an information line of the IPC (Escalation / De-Escalation this bill / previous bills, the sales tax lines, the escalation lines of an Escalation bill) was added to the Total and the Amount Payable (ipc_apply_edits). Now such a figure is printed but never changes the totals; the escalation effect on a payment is "Adj. of Escalation / Savings" on the bill, which the IPC and the Statement both use. No existing bill in the 21 Nov 2026 backup had such a typed figure (585 NP + 49 R&M certificates unchanged).
- Sheet page: a red notice when the IPC Amount Payable and the Statement Amount Payable (E) differ (running / final / escalation and material bills), with the difference.
- P.O lines: W.H # (warehouse number) for each P.O (bill_po.wh_no); printed on the IPC (P.O # and W.H # lines), in the Statement box (P.O # / W.H # of the bill, else the project's) and in the "P.O's of the bills" table.

## What's new in v2.65.2 (no database update; still 064)
- Material IPC: the Escalation / De-Escalation lines (this bill / previous bills) are no longer printed — they are on the material bill only and never counted. The sheet page has a tick "Show the escalation / de-escalation lines on this IPC" (bill doc ipc_show_esc) to print them for one IPC, as information only.
- Sheet page (Statement of Account & IPC): "P.O's of this bill" table at the top (P.O #, W.H #, date, amount; Section B + Admin; locked when paid) — the same list as on the bill page (bill_po). The project P.O # / W.H # boxes are relabelled "only for bills with no P.O lines".

## What's new in v2.65.3 (no database update; still 064)
- At the user's request the cement / steel material lines are removed everywhere (bill page, Material IPC, Material Statement) — back to the old format; the "Bill — bill no. / stages" box is back on the material sheet page. (Table bill_mat_items stays in the database, unused.)
- Escalation / De-Escalation are not on the Material Payment Certificate any more (no tick either). The Material Statement of Account shows them as two information columns per bill ("Escalation (info only)", "De-Esc. (info only)") and one information line under the summary (to date and this bill) — never counted in any total. Payment still follows "Adj. of Escalation / Savings" on the bill, on both documents.
- Checked on the 21 Nov 2026 backup: 585 NP + 49 R&M certificates give the same amounts as before.

## What's new in v2.65.4 (no database update; still 064)
- Material Payment Certificate exactly as the user's template (Material_IPC_6566_MRB_01): the four Escalation / De-Escalation lines (this bill, previous bills) are shown again — information only, never counted in the total or the Amount Payable (a figure typed on them does not change the totals either, v2.65.1). Header: P.O # only (no W.H # line on the material certificate; W.H # stays on the bill, the sheet page and the Statement). The Material Statement keeps its escalation information columns (v2.65.3).
- Checked: the certificate of 6566 MRB 01 from the 21 Nov 2026 backup prints the same lines and figures as the template (only differences: the hand-typed "P.O # -4,282" and "M/S" in the template). 585 NP + 49 R&M certificates unchanged.

## What's new in v2.65.5 (no database update; still 064)
- New Construction (Services contract) — CRF is now tax inclusive. Before, the PRA / SRB was added on the awarded amount + CRF, so the tax already inside a CRF was counted twice.
- IPC section A now prints: Amount of Contract (original) → PRA / SRB → Amount of Contract with PRA / SRB → Add: CRF # … (incl. PRA / SRB) → Total Amount of Contract (revised) = awarded with tax + CRF. Same layout as the R&M certificate.
- Additional Work and Escalation are unchanged: typed without tax, tax added at the project rate, shown before the tax line.
- The same total is used in the box on the right (Amount of Contract, Remaining, % of work done), the Statement of Account box and additions table (CRF shows no tax), the sheet page summary and the project page. Material Supply contracts and R&M are not affected.
- CRF lines already saved are now read as tax inclusive: check any CRF that was typed without tax.

## What's new in v2.65.6 (no database update; still 064)
- Sign-in screen: **Forgot password?** link. The user types the email or username; a link to set a new password is emailed to the address registered on the Users page (same SMTP settings as the payment emails).
- The link works once and for 1 hour (signed with the app key and the current password — no new table). The new password must be 8+ characters; it also clears a login lock. A confirmation email is sent after the change.
- The screen never says whether an email is registered. Inactive users get no email. One email per user every 5 minutes.
- Payment Emails → Email settings: new box "ERP web address (for password reset links)", e.g. https://tcfengineering.org/erp. If empty, the address the page was opened on is used.
- Audit log: every request (emailed / failed) and every reset is recorded on the user.

## What's new in v2.65.7 (no database update; still 064)
- New file **api.php** — a read-only API for Power BI. Locked with a key: add `'api_key' => '…32+ random letters and digits…',` to app/config.php (24 characters minimum). Without the key it answers {"error":"Forbidden"}.
- Data sets (add &data=…): rm_le, rm_projects, rm_bills, nc_projects, nc_bills, solar_projects, solar_bills, opex_claims. api.php?key=KEY alone lists them. R&M and OPEX are for one FY (current, or &fy=2025-26); rm_le also takes &by=proj.
- The figures come from the same views the ERP pages use (R&M L.E calculation is shared with the L.E page through one line in app/pages/maint_le.php).
- The API cannot change anything in the ERP.

## What's new in v2.65.8 (no database update; still 064)
- New page **Billing Dashboard** (menu: ALL SECTIONS → Billing Dashboard; also open to Management). Files: app/pages/bill_dash.php and assets/bill_dash.js. The Combined Bill Tracker is unchanged.
- Read-only: the page only reads bills. It has no save, cancel or delete action and writes nothing to the database.
- Tabs: All sections, New Construction, Solar, School Building R&M, Departmental OPEX. Cards: Total Group Billings (all years), Received at HO, Processed (handed to Accounts), Submitted to Finance, Paid (this FY); Unpaid, With Accounts, Pending in Finance, Finance overdue > 7 WD, Returned by Finance.
- "Where is the delay?": Site (invoice → HO receiving, calendar days), Engineering / Cost (HO receiving → Finance), Finance (from submission only).
- Finance timeline: 7 working days after the submission date (submission day = day 0). Bands 0–3 / 4–6 / 7 (due) / 8+ (overdue). Working days skip the weekend days in Settings; public holidays come in Phase 2. Urgent payments (3 working days) come in Phase 3.
- Click any number → split by section → list of bills (search box) → one bill's journey (dates, days at each step, who handles it, due date). The list total always equals the number clicked.
- Management sees no contractor / staff names and no links into bill pages (same rule as the other dashboards). Only Admin can download a list (CSV).
- This version also contains v2.65.7 (api.php) if it was not installed yet.

## What's new in v2.65.9 (DATABASE UPDATE 065 — press Settings → "Run updates")
- Update 065 only ADDS: tables holidays, urgent_marks, finance_alerts, finance_alert_bills and six settings. No existing table or bill is changed or deleted.
- **Holidays**: Pakistan public holidays 2026 (Cabinet Division list and later notifications) and the fixed-date 2027 ones are loaded. Working days on the Billing Dashboard and in the email skip them. Admin edits the list on ALL SECTIONS → **Billing Alerts & Holidays** (add Eid / Ashura / Milad 2027 when notified).
- **Urgent payments**: Irfan (B), Ammad (E), Abbas (C) and Admin can mark an unpaid bill URGENT from the Billing Dashboard (open the bill → "Mark as URGENT", reason required), and remove the mark (reason required). Every mark and removal is kept as history and in the Audit Log. The bill itself is not changed.
- Urgent timeline: 3 working days from the mark (from the Finance submission day if marked earlier). If the normal 7-day date comes first, that date applies.
- **Finance aging email**: once on each working day after 09:30 (Pakistan time), while bills are pending in Finance (bills submitted to Finance only). 1) aging summary by section: 0–3 / 4–6 / 7 (due today) / 8+ working days, total, overdue, urgent, oldest; 2) overdue bills — urgent over 3 working days, normal over 7; 3) every other bill in Finance with its aging, due date and status. To / CC are filled from the Users page (Section B, E → To; Section A, C → CC) and can be changed on Billing Alerts & Holidays, with "Send test to me" and "Send now". Uses the payment-email sending settings. Every email is logged.
- **Cron**: run cron.php every 30 minutes (Minute */30, other boxes *). It makes one backup a day and sends the email once a day.
- Billing Dashboard: URGENT overdue card, live URGENT panel, Urgent column in the section table and bill lists, urgent box and history on the bill journey.

## What's new in v2.74.0 (no new database update)
- **Billing Dashboard → "Track a bill by Scan ID"** at the top of the page: type the Bill Scan ID that Finance gives (or part of it; spaces, dashes and slashes are ignored) and the matching bills show at once: section, Unit ID, school / project, amount, status now (At HO / With Accounts / In Finance / Overdue / Paid), date submitted to Finance, Finance age, due date and paid date. Click a bill (or press Enter when one bill is found) to open its full journey. An old Scan ID from before a bill was Returned by Finance also finds the bill and shows its new Scan ID. A link like `index.php?p=bill_dash&scan=12345` opens the dashboard with that Scan ID already searched.
- Next to the box: **"In Finance without Scan ID"** — bills submitted to Finance where no Scan ID was typed; click it for the list.
- Bill journey shows the Bill Scan ID and any earlier Scan IDs. The bill-list search also finds Scan IDs, and the Excel CSV download has a Bill Scan ID column.
- Read-only, like the rest of the dashboard. Bills paid before the current financial year are not in the dashboard, so their Scan IDs are not found here.

## What's new in v2.73.0 (no new database update — if you are on v2.69 / v2.70, Settings → "Run updates" applies 070 / 071)
- **Abbas ticks the PO items himself.** After "Receive bill", a bill within the PO opens its PO page straight away: Abbas pastes the Unit IDs from the invoice and saves the items (invoice lower than the PO value = saving, no revision). No step for Amanullah. Abbas corrects a wrong amount or PO himself on Solar PO Bills ("Correct").
- **Invoice above the PO**: the bill shows "Needs PO revision — Amanullah". Amanullah revises the PO for the additional work — raised and approved by himself, only the reason is typed (no approval no. / approved by). Then Abbas ticks the items. A fully billed PO stays in the list so an invoice above it can still be tagged.
- **Billing Dashboard**: every Solar bill received by Abbas is in the Solar lists from the day it is received — tagged to a PO ("Solar Bill (Solar PO — items not ticked)" until the items are ticked) or not yet tagged ("Solar Bill (no PO in the ERP yet)", received at HO). A line on top counts both.

## What's new in v2.72.0 (no new database update — if you are on v2.69 / v2.70, Settings → "Run updates" applies 070 / 071)
- **Invoice above the PO → PO revision with additional approval.** Abbas can receive and tag a Solar bill even when it is more than what is left on the PO; it shows "Needs PO revision · Rs … over". Amanullah presses "Revise the PO", adds the extra quantity / line, and — whenever a Solar PO amount goes up — must type the additional approval (approval no., date, approved by, reason). The PO is saved as the next revision and the approvals are listed on the PO page ("PO increases with additional approval"). Until then the bill's items cannot be saved.
- **Invoice below the PO → no revision.** Amanullah ticks the items; if they are worth more than the invoice, it is accepted and the difference is shown as a saving on the bill ("1 · saving Rs …"). The items carry the invoice amount. When every item of a PO is billed, nothing is left "open": the PO shows the saving instead.

## What's new in v2.71.0 (DATABASE UPDATE 071 — press Settings → "Run updates")
Solar PO bills now follow the New Construction way of working — one person for each job:
- **Abbas (Section C) receives every Solar bill**: SOLAR → Solar PO Bills → "Receive a Solar bill at HO": supplier, bill amount, invoice no. and date, HO date, and the PO of the bill. The supplier's POs come first and a PO whose open amount equals the bill is marked. No PO in the ERP yet → the bill waits in "Waiting for a PO" and Abbas tags it once Amanullah makes the PO. The same invoice of the same supplier cannot be received twice. Abbas also records the advance invoice of a PO and hands bills to Accounts (With Accounts).
- **Amanullah (Section F) adds the PO item details**: on the PO page, "Bills received at HO — waiting for item details" → tick the PO items of the bill (Unit ID search / paste). The items must add up to the bill amount. If they cannot, "Send back to Abbas" with the reason; Abbas corrects the amount or the PO under "Sent back by Amanullah" and sends it again. A bill goes to Accounts only after its item details. Amanullah keeps making and changing Solar POs and the advance %; he no longer makes bills or moves stages.
- **Irfan (Section B) — Solar payment certificate and statement of account** (PO page → "Certificate & statement", or the bill page): the certificate in the Solar template (campus rows with Area, Unit I.D, School I.D; advance recovery; schedule of items) and the statement of account in the New Construction layout (A–H, the PO box, every bill of the PO). Tax: inclusive of govt. tax (nothing deducted) or exclusive (withholding tax % deducted); up to two other deductions. Certificate for the advance of a PO too. Irfan then enters In Finance (Bill Scan ID) and Paid (net after tax filled in); the contractor gets the payment email as for every bill.
- The last bill of a PO recovers whatever advance is left. A Solar PO bill's amount and advance % are changed only through the PO page (locked on the bill page except for Admin).
- Billing Dashboard: one line with Solar PO bills waiting for a PO / for item details / sent back to Abbas.
- Database update 071 only ADDS four columns to po_links and one table (po_bill_wait). Bills already made from POs (v2.70) stay as they are.

## What's new in v2.70.1 (no new database update — if you are on v2.69, Settings → "Run updates" applies 070)
- **Solar PO rights — Amanullah (Section F)**: makes and changes Solar POs (with Admin), adds / removes lines, the advance, makes the bills, and moves each bill At HO → With Accounts → In Finance (bill submitted). After submission the ERP's normal rights apply (Paid: Accounts, Section B). On the bill page of a Solar PO bill Amanullah can also fill the invoice, HO, handover, submission date and Scan ID until the bill is submitted. Naveed keeps OFM POs; Abbas keeps OFM bills. OFM PO bills now move by the ERP's normal rights (Abbas: At HO, With Accounts; Accounts: In Finance, Paid).
- **Find items by Unit ID** when making a bill: a search box (Unit ID or school), "Paste Unit IDs to tick" (e.g. 5433, 5344 3720 — ticks every open line of those schools and says which Unit IDs are not on the PO or already fully billed), Tick all shown, Clear ticks, Show ticked only, and a running count. The same search box is on "Items of this PO" and on the lines when changing a PO.
- **Advance on a Solar PO is editable**: on the PO page add an advance %, change it or remove it (saved as the next revision); bills of the PO not yet paid follow the new %. A recorded advance can be changed (amount, invoice date) or un-recorded. All of this stops once a bill of the PO is paid or the advance is submitted to Finance.

## What's new in v2.70.0 (DATABASE UPDATE 070 — press Settings → "Run updates")
- **Solar PO — add / remove the PR lines**: on "Change this PO" every line has − / + on the quantity, **Remove** (the line is struck out, not deleted — **Restore** brings it back) and **+ Add line** (marked "Added · not in PR"). A PR qty column and a box show PR total, removed / reduced, added / increased and PO total. When the PO differs from the PR a one-line reason is required (it replaces the old "PO must equal the PR" block). Removed lines are not printed on the PO PDF. Each save is a new revision as before.
- **A PO is billed many times, item by item (Option B)**: "Make a bill from this PO" lists every PO line with PO qty, billed, left; tick the items in the supplier's invoice and their quantity — the amount comes from the PO rates. The PO stays open until every line is billed. OFM PO → OFM bills on the project (Abbas). Solar PO → Solar 01, Solar 02 … and the last one Solar Final, all in the PO's own Solar project under the Solar head of the PO (Abbas or Amanullah). A billed line cannot be removed or cut below what is billed.
- **Advance (Option C)** — Solar PO with an advance %: "Record advance" (amount = advance % of the PO, the advance invoice date) on the PO page. Every bill then deducts the same % as advance recovery; the last bill (Solar Final) deducts whatever is left. Uses the advance boxes of the Solar Only project, as before.
- **Bill stage on the PO page**: every bill of the PO (and the advance) shows At HO → With Accounts → In Finance (Bill Scan ID) → Paid, and moves one step at a time from the PO page: Solar POs by Amanullah (Section F), OFM POs by Abbas (Section C), and Admin. The date cannot be in the future or before the previous step. Paid bills are locked.
- **Items paid**: "Items of this PO" shows each line as Not billed / Part billed / the bill's stage / Paid, with Paid, Billed-not-paid and Not-billed totals. An item turns Paid by itself when the bill it is in is paid.
- Database update 070 only ADDS one table (po_bill_lines). No existing bill, PO or figure is changed; bills made by amount in v2.69 stay as they are (shown as "by amount").

## What's new in v2.69.0 (DATABASE UPDATE 069 — press Settings → "Run updates")
- **Bill from a PO** (Abbas, Section C + Admin): on every PO with money still open, "Make the OFM bill / Solar bill from this PO" — type the supplier's invoice no. and date, the amount is filled (what is still open on the PO, can be lowered for a part bill). OFM PO → OFM bill on its New Construction project with supplier, PO No. (and its P.O line) filled in. Solar PO → ONE bill for the whole PO, in a Solar Only project made for the PO ("PO … · Solar budget head"). The bill is linked to the PO by itself and follows the normal bill flow (HO receiving, Finance, payment).
- **Solar budget head on the Solar PO**: choose the Solar head (EEP CL-00001 Solar System / CL-00002 new school / CL-00003 existing schools) on the PO; its bill is charged there.
- **Billing Dashboard**: OFM bills show their PO No. after the invoice no. in the bill lists, a line shows OFM bills not yet paid (at HO / with Accounts / in Finance) and paid this year; Solar PO bills read "Solar Bill (Solar PO)".
- **Overdue payment email**: the first column is now **Bill Scan ID** (the ID Finance gives). A bill without a Scan ID shows "no Scan ID" with its ERP No.
- **Payment certificate amounts**: when a New Construction certificate (Statement of Account / IPC) is saved and the bill's own Workdone is empty, the certificate's work done and tax are copied into the bill, so it shows on the Billing Dashboard. Data Check → G lists the bills whose amount is only on the certificate, with "Fill from certificate". Paid bills are locked and never changed.
- **Rights**: Abbas (C) can type the invoice no. and invoice date on New Construction, Material / OFM, Solar and R&M bills. Irfan (B) can type the Contractor Name and Material Supplier name on New Construction projects.

## What's new in v2.68.0 (DATABASE UPDATE 068 — press Settings → "Run updates")
- **OFM Purchase Orders (New Construction)** — NEW CONSTRUCTION → OFM Purchase Orders, or "+ OFM PO" on the project's OFM bills tab. Made by Naveed (Section D) and Admin, in the PO-73 layout. "Upload the material Excel" reads the sheet in the browser (supplier block, lines, terms, signatures) and fills the PO; every box can be changed. Next PO No. 074-2026-Engineering (Settings: po_next_no), can be typed over. No approval step. A change after saving makes Revision 1, 2 …; old versions and their PDFs are kept.
- **Solar POs from the approved PR** — SOLAR → Solar POs (from PR). Upload the PR PDF: it is read in the browser and **never sent to or saved on the server**; PR No., date, expense type, purpose, advance %, item code and every line (item, Unit ID, qty, rate, amount) fill the PO. The PO cannot be saved while its total differs from the PR total. Vendor from the supplier list. Expense type "Fixed assets" → CAPEX, else OPEX (can be changed). Region / area of each line come from the school list by Unit ID.
- **PO Register** (OVERVIEW → PO Register): every PO with PO amount, billed, paid, still open and status (Open → Bill received → Submitted to Finance → Paid / Partly billed → Closed). Abbas (Section C) links the supplier's bill on the PO page; the bill itself is not changed. Close / re-open (with a note); cancel only while no bill is linked. One line on the Billing Dashboard shows open POs.
- **LOA — New Construction** (Abbas + Admin) in the R&M LOA layout, from the project's award (Services, or Material Supply on 2 LOA projects); and **Solar LOA** (Amanullah + Admin) in the Hasnain Techno layout, with sites picked from the Solar lists, Price/kW and total worked out, amount in words written by the ERP. Numbers 2627-NC-LOA-001 / 2627-SOL-LOA-001 (can be typed over). The R&M LOA is unchanged.
- **PO & LOA Templates** (SETUP → Admin): wording of the OFM PO, Solar PO, NC LOA and Solar LOA. A saved document keeps its own wording; a template change never alters it.
- **OPEX / CAPEX View** (BUDGET & REPORTS, Admin + Management): the same budget and consumed figures as Budget vs Consumed, grouped into CAPEX (New Construction, Solar installation & assets) and OPEX (all R&M heads, Departmental OPEX), with open POs shown apart as committed.
- **New Construction Dashboard — OFM block**: projects with OFM bought, by material (Steel, Cement, Bricks, Paint, Solar), bought vs planned OFM cost (within / above plan / no plan). New Construction OFM is never deducted from the contractor. Project page (OFM bills tab): planned vs bought and the project's POs / LOAs.
- **Data Check** (SYSTEM, Admin): same Unit ID on two projects, the same supplier written two ways (Merge), the same invoice no. on two bills, empty R&M projects, OFM bills with Rs 0, budget kept twice. The ERP only highlights; Keep / Mark OK / Merge / Delete are your choice, Delete only where nothing hangs on the record (no bill, advance, accrual, PO or LOA), and every choice is in the Audit Log.
- Database update 068 only ADDS four tables (erp_docs, erp_doc_revisions, po_links, data_check_marks), two settings and three Audit Log names. No existing data, bill, report or dashboard figure is changed.

## What's new in v2.67.1 (menu only — no database update)
- **Left menu grouped by the 4 business heads**: Overview · New Construction · Solar · Repair & Maintenance (R&M) · Departmental OPEX · Budget & Reports · Setup & Master Data · System. Each head opens with its Dashboard.
- Groups open and close (click the heading); the group of the open page always stays open; your choice is remembered in the browser. Budget & Reports, Setup & Master Data and System start closed.
- Renamed: New Projects → New Construction; School Building R&M → Repair & Maintenance (R&M); Mobilization Advances → Contractor Advances; Project Report (Year-wise) → Cost Report (Year-wise); Project Report → Single Project Report; Bill Tracker → Bill Checks; Claims → Employee Claims; Paid till Sept → Opening Paid (Jul–Sep); Budget → Budget vs Consumed; Reports → Reports (any head, any period).
- Moved: Single Project Report, Year-End Accrual & Cashflow, Flagged Projects → New Construction; Sales Tax Approvals → Overview; Billing Alerts & Holidays, Budget Entry, Dropdown Lists, Contractor List (Admin + Section D, once) → Setup & Master Data; Data + Admin → System.
- Removed from the menu only (pages kept, old links work): Solar Bill Tracker, R&M Bill Tracker, Claims Tracker — the same figures are on the Billing Dashboard and the OPEX Dashboard. OFM Log Book removed from Management's menu (the page never opened for Management).
- Nothing else changed: no page, dashboard, chart, colour, calculation, database or access right.

## What's new in v2.67.0 (DATABASE UPDATE 067 — press Settings → "Run updates")
- **Employee claims & advances — three categories.** "+ New entry" (Opex Claims / Staff Advances) asks Abbas (C) first: 1. Self Expense Claim (reimbursement), 2. Advance Request, 3. Advance + Self Expense Claim (advance settlement). Existing claims stay Self Expense Claims.
- **Advance Request** (new page per advance): request date, requested amount, purpose, HO receiving (Abbas); submission in Finance, **Advance Code** from Finance (unique — the same code cannot be used twice), paid date, amount issued, refund deposited + date (Ammad, Section E). Never counted in the OPEX budget. Cancelled with a reason instead of deleted (an advance with a code or claims is never deleted).
- **Advance settlement claims** are linked to one advance (only open advances of the same person can be picked). The ERP adjusts the advance against the verified amount (oldest claim first, never more than issued); Net payable = verified − adjusted. Ammad chooses per claim: "Keep open for the next claim" or "Close – employee refunds the balance" (→ Refund Pending until the refund is recorded). Several claims (also on different budget heads) can settle one advance.
- **Claim page**: Claimed Amount (Abbas) and Verified Amount (Ammad, counts in budget), receipts attached (count), expense breakdown lines (date, description, claimed / verified — their totals fill the amounts). Abbas can now fill Claim date and Claim details. Warnings for a possible duplicate (same person, claim date and claimed amount, or same PR No.) and when the person has an open advance.
- **Statuses (automatic)**: Requested → In Finance → Issued / Outstanding → Partially Settled → Fully Settled, or Refund Pending → Refunded / Closed; Cancelled.
- **Staff Advances dashboard** (DEPARTMENTAL OPEX → Staff Advances): issued, outstanding, partially settled, fully settled, refund pending, overdue (more than 30 days, Settings), requested not paid; aging 0–7 / 8–15 / 16–30 / 31–60 / 60+ days since paid; department-wise, employee-wise, register; filters (employee, department, Advance Code, paid dates, status, aging). Every number opens its list. Management sees totals only (no names).
- **Budget unchanged**: a claim still counts its verified amount when its payment date is entered. A settlement with nothing to pay gets its settled date in "Payment / settled date". Advances and refunds never touch the budget. The old Recovery % stays only on old claims that have it.
- **One Departmental OPEX Dashboard** (DEPARTMENTAL OPEX → Opex Dashboard, same link; replaces the earlier page): headline (budget, consumed, pending, balance, advances outstanding, overdue advances); budget vs consumed by head (chart + table with Jul–Sep opening, claims paid, pending, balance, % used); month-wise spending with running total against the budget; claims by stage, claims in process and days waiting in Finance; Self Expense vs Advance Settlement; staff advances with aging and oldest outstanding; top 10 people, every person and department-wise. Filters: year, budget head, department, person, category, stage. Every number, bar and slice opens the list behind it. Management sees totals only (no names) and uses this one dashboard (the Staff Advances page stays Ammad's working list).
- Update 067 is additive only (new columns, one new table opex_claim_lines, field rights). No claim, advance or amount is changed or deleted.

## What's new in v2.66.0 (DATABASE UPDATE 066 — press Settings → "Run updates")
- **One R&M Dashboard** (SCHOOL BUILDING R&M → R&M Dashboard, same link as before), chart-based layout: headline numbers, budget Engineering vs Regional, status donut, aging chart, regions, alerts, all-contractor table with detail (on time = final bill received in Engineering within 14 days of the LOA completion date), money position, OFM, payments by month. budget & money, project status (counted by project, Unit IDs shown), LOA completion aging in calendar days (due in 7 days, overdue 1–7 / 8–15 / 16–30 / 30+, completed on time / late), upcoming alerts, overdue list, contractor-wise table, money position charts, OFM, month-wise payments and bills by stage and type. Every number opens its list; 10 filters. Committed completion date = the date on the LOA letter (typed, else LOA date + 3 months as printed).
- **OFM material on R&M projects**: Naveed (D), Inam (A) and Admin record OFM material issued to an awarded project (material, supplier, DC No., quantity, unit, value, date, remarks). Never deleted — cancelled with a reason.
- **OFM deduction on R&M running / final bills** (Ammad, Section E): "OFM deduction" and "OFM note" on the bill. Suggested = paid to the supplier (else the supplier's OFM bill, else the issued value) minus earlier deductions. The IPC shows "OFM material recovered (…)" under C. Deduction and the amount payable drops by it. Red warnings when the supplier bill is not in the ERP, when less is deducted without a note, and on a final bill with OFM still not recovered.
- **No double counting**: R&M project cost (bills received, paid, closed actual / L.E), the yearly closing report and the Billing Dashboard use bill amounts after the OFM recovered.
- **OFM Log Book** (SCHOOL BUILDING R&M → OFM Log Book): per project issued / paid to supplier / recovered / balance, with the issues, supplier bills and deductions; Excel for Admin.
- Update 066 records the two earlier "Paint Deduction" IPC wordings (Rs 253,644 and Rs 446,739) as OFM deductions, marked "please confirm".
- **Billing Dashboard**: new "Bills by type and stage" table. The **Combined Bill Tracker** is retired: its link opens the Billing Dashboard. No data removed.
