# Daily Site Report API handoff

The operating portal can create an incomplete draft, upload a signature and optional attachments, submit the saved report, and approve it. Submission and approval each generate a private PDF. The report uses the existing numeric staff profile ID as the employee ID.

## Access

| Account | List and read | Write |
| --- | --- | --- |
| Active technician | Own drafts, submitted reports and approved reports | Create, edit and upload to own draft, then submit |
| Active admin or management | All reports | Edit representative details and ordinary attachments in any state. Approve a submitted report. |
| Active supervisor | Submitted and approved reports | Approve a submitted report |
| Other portal roles | No report access | No report access |

The owning technician, Admin and Management can read draft files. Only the owning technician can change the signature and declaration in a draft. Report-level permissions also protect the latest PDF.

## Routes

Use the portal's authenticated API client with credentials and `Accept: application/json`. Obtain the existing CSRF token from `GET /api/auth/csrf` and send it as `X-CSRF-TOKEN` on writes. Paths below are relative to **`/api/operations/site-reports`**. JSON successes use the existing `{data, message}` envelope.

| Method | Path | Input | Success |
| --- | --- | --- | --- |
| GET | `/` | Optional `status=draft\|submitted\|approved` and `page` | 200. Laravel paginator in `data`, 25 records per page, newest first. Rows omit the files collection. |
| POST | `/` | `project_id` from an open assignment belonging to the signed-in technician, plus optional draft fields | 201. Saved report detail with `files`. |
| GET | `/{id}` | None | 200. Detail with all file metadata. |
| GET | `/{id}/assignment-projects` | Admin or Management | 200. Projects from the report technician’s active assignments. |
| GET | `/{id}/assignment-options` | Admin or Management | 200. Active assignments, each with a project and active technician. |
| PATCH | `/{id}` | Changed report fields | 200. Updated detail. Manager edits preserve the signature, declaration and workflow status. |
| DELETE | `/{id}` | None | 204. The owning technician deletes their draft and its files. Other users receive 403. Submitted and approved reports return 409 for the owner. |
| POST | `/{id}/files` | Multipart `category` and one `file` | 201. Saved file metadata. Uploading a signature replaces the previous signature. |
| GET | `/{id}/files/{fileId}` | None | 200. Private binary file with the stored MIME type. |
| DELETE | `/{id}/files/{fileId}` | None | 204. Removes an editable attachment. |
| POST | `/{id}/submit` | Multipart `signature` (signature.png, up to 5 MiB) and `declaration_confirmed=1` | 200. Submitted detail with the private signature, `submitted_at` and `pdf_url`. |
| POST | `/{id}/approve` | Empty body | 200. Approved detail with `approved_by`, `approver_name`, `approved_at`, and `pdf_url`. |
| GET | `/{id}/pdf` | None | 200. Latest PDF inline, with content type `application/pdf`. Drafts return 409. |

## Draft fields

| Key | Type | Behavior |
| --- | --- | --- |
| `project_id` | Required integer on creation, optional on manager edits | Admin and Management can PATCH a project from the report technician’s open assignments at any report status. |
| `assignment_id` | Optional integer on manager edits | Transfers the report to the selected assignment’s technician and project. Send the displayed `assignment_user_id` and `project_id` alongside it to detect a stale selection. |
| `representative_name`, `representative_position` | Strings, 255 each | Both required on submission. |
| `representative_phone` | Nullable string, 50 | Optional. Preserve prefixes and leading zeros. |
| `declaration_confirmed` | JSON boolean | Defaults to false. Must be true on submission. |

All text fields can be empty or null while drafting. Omitted PATCH fields retain their saved values. `GET /api/operations/projects/assignments` returns the technician's paginated assignments. Start the report from an open assignment. Admin and Management can move an open assignment to a different project. Moving an assignment affects future reports. To move an existing report, edit its project separately.

To edit an active assignment, Admin or Management can send `project_id`, `user_id` (active technician), or both to `PATCH /api/operations/projects/assignments/{assignmentId}`. A finished period can coexist with one active assignment for the same pair. Remove a single period by assignment ID.

Filter the paginated assignment list with `status=open` (Active) or `status=closed` (Finished). The portal defaults to Active and retains the filter when browsing a technician’s assignments.

List and detail responses include `technician` and `approver` as nullable objects with `id` and `name`, and `project` as a nullable object with `id`, `name`, `location` and `main_contractor_name`. The numeric technician ID is the employee ID. The existing response keys `technician_name`, `employee_id`, `approver_name`, `project_name`, `project_location` and `main_contractor_name` are read-only aliases derived from those relations. Correct missing project details through the existing project management workflow. For historical drafts missing their project, start a new report from an open assignment.

Use `created_at` for the report date and time. The signed-in technician owns the draft. Approval identity, state and timestamps are server-controlled. API reads reflect current related records. The submitted PDF captures the values at submission. Approval adds a page to that saved PDF, preserving the signed pages.

## Files and signature

| Category | Extensions | Per-file limit | Use |
| --- | --- | --- | --- |
| `site_photo` | JPG, JPEG, PNG, PDF | 10 MiB | Optional site attachment |
| `worksheet` | JPG, JPEG, PNG, PDF | 10 MiB | Optional worksheet |
| `finished_work_photo` | JPG, JPEG, PNG, PDF | 10 MiB | Optional finished-work attachment |
| `signature` | JPG, JPEG, PNG | 5 MiB | Required foreman or site engineer signature |

Send one file per request using `FormData`. Let the browser set the multipart boundary. Both file extension and content type are checked. File metadata contains `id`, `report_id`, `category`, `original_name`, `mime_type`, `size` in bytes, timestamps and a relative `view_url`. Use returned `view_url` and `pdf_url` values as already-prefixed API paths. Downloads require portal credentials. A report with just a signature can be submitted.

The PDF embeds the signature and the first four JPEG/PNG finished-work photos by upload ID. PDFs uploaded under the finished-work category remain downloadable. Site photos, worksheets and additional finished-work files remain available on the report. The approved edition includes the approver and approval time. PDF times are labeled UTC.

## Save and submit example

1. From the assignment for project 7, `POST /` with `{"project_id":7}`. Keep the returned report ID.
2. `PATCH /{id}` with the current draft values.

```json
{
  "representative_name": "Omar Hassan",
  "representative_position": "Site engineer",
  "declaration_confirmed": true
}
```

3. Capture the handwritten signature and confirm the declaration. Saving a draft can omit both.
4. Send the PNG and declaration together to `POST /{id}/submit`. The server validates the report and visible ink, then saves the signature, declaration and PDF together. Existing clients may still submit an empty request when a valid signature and confirmed declaration are already stored. Read the saved image through its authenticated `view_url`.
5. A reviewer opens the submitted report and calls `POST /{id}/approve`. Use the returned detail to refresh approval metadata and reopen the PDF.

The exact checkbox label is **I confirm that the information provided in this daily site report is accurate and complete.**

## Errors and retries

- **422** returns Laravel's `{message, errors: {field: [messages]}}`. Submission keys include `project_id`, `project_name`, `project_location`, `main_contractor_name`, `representative_name`, `representative_position`, `signature`, and `declaration_confirmed`. Group project metadata errors with the read-only project details. Upload errors use `file` or `category`.
- **401**, **403** and **419** use normal portal session, permission and CSRF handling. **404** includes a file ID that does not belong to the requested report.
- **409** indicates a lifecycle conflict, such as editing or deleting a file after submission, approving a draft, or requesting a draft PDF. Re-fetch detail.
- A PDF or storage failure leaves the report in its prior state. Retrying submit or approve after success returns the saved state without issuing another PDF or changing the recorded time.
- Creating a new draft and adding an ordinary attachment are separate create operations. After an ambiguous network failure, re-fetch the list or detail before resending. Disable duplicate clicks in the UI.

## Backend operations

Install the committed Composer lockfile, run Laravel migrations, and give the application write access to its existing private storage and the mPDF cache under `storage/framework/cache/site-report-pdf`. Allow multipart requests larger than 10 MiB at the web-server and PHP body limit, with a PHP per-upload limit of at least 10 MiB. No public storage link is needed for reports. The report-specific regression suite is `php artisan test --filter=DailySiteReportTest`.
