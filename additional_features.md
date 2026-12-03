Context: We're continuing work on the Customer Specific Requirement (CSR) system. You've already run /init and implemented the earlier modifications. Steps 1, 2, 5, 6, 7, 8 and 9 of the CSR workflow below are already built and working. Do NOT rewrite or change their behavior unless an integration point requires it, and tell me first if so.

Full workflow (for reference):
1. DCC Staff reviews the document from YEC, updates the affected documents in the ACDCS System, and prepares an Excel file (CSR Matrix) and a PDF file (CSR Manual). [DONE]
2. DCC Staff uploads the CSR Matrix (Excel) and CSR Manual (PDF). [DONE]
3. QAS Staff downloads the CSR Matrix and CSR Manual to review, updates the CSR Matrix, and re-uploads it for SCM Approval. [NEW]
4. SCM Approval. If disapproved, it goes back to QAS Staff for update and resubmission. [NEW]
5. Review team checks and carries out the necessary requirements/actions for CSR compliance. [DONE]
6. Review team uploads review/training records (PDF and/or Excel). [DONE]
7. Section Head approval. If disapproved, it goes back to review staff for update and resubmission. [DONE]
8. QAS Section Head approval/conformance. If disapproved, it goes back to review staff for update and resubmission. [DONE]
9. Once accepted by the QAS Section Head, the CSR application is done automatically. [DONE]
10. Dashboard Monitoring Table for CSR review. [NEW]

## Task: add Steps 3, 4 and 10

### Step 3: QAS Staff review stage
- Add a QAS Staff review stage between DCC upload (Step 2) and SCM Approval (Step 4).
- After DCC uploads, the CSR status moves to "For QAS Review" and becomes visible to QAS Staff.
- QAS Staff must be able to:
  - Download the CSR Matrix (Excel) and the CSR Manual (PDF).
  - Re-upload an updated CSR Matrix (Excel). The CSR Manual is download-only for QAS.
  - Submit it for SCM Approval, which moves the status to "For SCM Approval" (Step 4).
- Keep the DCC-uploaded file versions in history. Each QAS re-upload is saved as a new version, not an overwrite.
- Only QAS Staff can act on this stage (role-based access).

### Step 4: SCM Approval stage
- Add an SCM Approval stage that receives CSRs submitted by QAS Staff.
- The SCM approver can view/download the latest CSR Matrix and the CSR Manual, then Approve or Disapprove.
- Disapprove requires a mandatory remarks/reason. The status returns to "For QAS Review" (Step 3), the remarks are visible to QAS Staff, and QAS can update the CSR Matrix and resubmit. This loop can repeat any number of times.
- Approve moves the CSR to the existing Review Team stage (Step 5). Hook into the current Step 5 entry point so the already-built steps 5 to 9 keep working unchanged.
- Only users with the SCM approver role can act on this stage.
- Show the approval/disapproval history (who, when, remarks, file version) on the CSR detail page.

### Both steps
- Log every action (download, upload, submit, approve, disapprove) in the audit trail/history, matching how the existing stages do it.
- Add notifications consistent with the existing stages, if there are any: DCC upload -> QAS Staff, QAS submit -> SCM, SCM disapprove -> QAS Staff, SCM approve -> Review Team.

### Step 10: Dashboard Monitoring Table
- Add a dashboard page or section with a monitoring table of CSRs received for review.
- Suggested columns (adapt to the existing data model): CSR No./Title, Customer, Date Received, Current Status/Stage, Last Review Date, Next Annual Review Date, Days Remaining, and Action (view details).
- Compute the Next Annual Review Date from the last completed review date or the date the CSR was received/applied, whichever fits the current data model. Tell me which field you use.
- Apply red highlighting to any row whose annual review date is nearing, using a configurable threshold constant (default 30 days before the due date). Overdue CSRs are also red, with an "Overdue" label to distinguish them.
- Add search/filter (by status, customer, due-soon only) and sort by next review date (ascending by default).
- Use the existing dashboard layout, styling and components.

## How to proceed
1. First, inspect the current codebase (models, routes/controllers, views, status/workflow logic, roles/permissions) and summarize how the existing workflow stages are implemented, especially how Step 2 hands off and how Step 5 is entered.
2. Propose a short plan listing the files you'll change or create, any database migrations needed, any new roles/statuses, and your assumptions. Wait for my confirmation before writing code.
3. After approval, implement in order: Step 3, then Step 4, then Step 10. Follow the project's existing conventions and code style.
4. Provide migrations for schema changes and keep existing data intact. Tell me how you'll handle existing CSR records that are already past Steps 3 and 4.
5. Finish with a test checklist covering the full flow: DCC upload -> QAS review/re-upload -> SCM disapprove -> QAS resubmit -> SCM approve -> remaining steps 5 to 9, plus the dashboard highlighting for near-due and overdue cases.