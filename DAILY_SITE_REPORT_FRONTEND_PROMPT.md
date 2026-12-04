# Frontend agent prompt

Implement the operating portal UI for **Daily Site Report** in the existing `msm-frontend` application. The Laravel API is implemented. Read `DAILY_SITE_REPORT_API_HANDOFF.md` in the backend repository for the exact routes, limits, permissions, examples and response shapes. Use the existing portal routes, session gates, forms, field-error components, private downloads, CSRF client and pagination. Keep the existing Daily Report Assignments workflow available.

## Technician experience

- Provide a Daily Site Reports entry for technicians. Start a draft from an open row in My assignments and pass that row's project ID when creating the report.
- Create the draft once and retain its ID. Display technician name, employee ID and the original report date/time from the returned record as read-only values. Reopen the saved report with its detail endpoint.
- Open every report in view mode. Show Edit for authorized users and enable the form only after Edit is selected. Return to view mode after saving.
- Display the assigned project's name, location and main contractor in the report. Admin and Management can select an active assignment in any report state, updating its technician and project together. Preserve the signature and display validation errors by the picker. The assignment editor lets these roles change the technician and project of an open assignment.
- Provide optional site-photo, worksheet and finished-work upload sections. Submit one file per multipart request and show existing files, upload errors, pending status and individual draft removal. Use the reusable handwritten board in the Signature & Declaration section.
- Collect the site representative's name and position and optional phone number. Label the signature as the foreman or site engineer's signature.
- Provide a checkbox with the exact label **I confirm that the information provided in this daily site report is accurate and complete.** Keep it unchecked on a new draft. Send the PNG as `signature` and the checked value as `declaration_confirmed=1` in the multipart submit request.
- **Save draft** must work with incomplete fields. **Submit report** first saves pending changes and waits for file uploads, then calls the submit action. Allow submission with a signature and zero optional attachments. Keep inputs on failure and map every server validation error to its field, including the signature and declaration.
- Show draft, submitted and approved states. Technicians can edit their own drafts. Display the authenticated PDF and the approval name and time when present.
- Let the owning technician delete a draft after confirmation. Return to the reports list after success.

## Reviewer experience

- Add a review list for admin, management and supervisor accounts using the server's paginated status filter. Enable **Approve** for submitted reports, show a pending state, then use the returned approval details and latest PDF.
- Admin and Management can open drafts and edit representative information and ordinary attachments in every state. Show the existing signature and declaration as read-only. A saved revision to a published report includes the editor and time on the latest PDF.
- Use existing portal handling for expired sessions and forbidden actions. A 409 response should refresh report detail to show the current state.

## Scope and acceptance

Work Details is out of scope. Omit service type, rebar diameter, quantity, work items and service summaries from the interface and request payloads.

Verify the following with test accounts and records:

1. Start a draft from an open assignment, save it, and reopen it. Confirm the project is read-only throughout and the original report time is preserved.
2. Submit an incomplete draft and see field-level errors. Complete it, upload only a signature, confirm the declaration and submit successfully.
3. Upload supported files in each category, replace a signature, remove a draft attachment and handle invalid types and sizes without losing the draft.
4. Verify ownership, read-only states and role-based approval. Confirm the approved PDF opens with the signature, project details, declaration, approver and approval time.
5. With five finished-work images and a PDF attachment, confirm the report detail retains all uploads and the generated PDF shows four finished-work images.
