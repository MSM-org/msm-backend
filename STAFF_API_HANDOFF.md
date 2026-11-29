# MSM staff API handoff

Use `GET /api/profile` for the signed-in person's profile and `GET /api/staff/{id}` for a profile opened from the directory. Both return the person's details and all document metadata in one response. Open a document using its `view_url` on the API origin.

## Session and permissions

Reuse the portal's cookie-based API client. Send credentials and `Accept: application/json`. For writes, send the session's CSRF token in `X-CSRF-TOKEN`. The existing `GET /api/auth/csrf` endpoint returns `csrf_token`.

| Signed-in role | Directory and editing | Profile and document viewing |
| --- | --- | --- |
| `admin` | All operations staff, including managers | Own profile and all operations staff |
| `management` | Non-management operations staff | Own profile and non-management operations staff |
| Other operations roles | No directory or editing | Own profile and documents |

Operations login accepts `management`, `technician`, `supervisor`, `hse_engineer`, `store_keeper`, and the existing `staff` role. Route these roles into the staff workspace and retain the returned role for permission checks. The admin workspace uses `admin`. Inactive accounts cannot use the staff API.

## Requests

| Method and path | Request | Success |
| --- | --- | --- |
| `GET /api/staff?page=1` | Optional page number | 200. Rows in `data.data`, with `data.current_page`, `data.last_page` and `data.total`. Up to 25 rows, ordered by name then ID. |
| `POST /api/staff` | JSON staff fields | 201. Created profile in `data`. |
| `PATCH /api/staff/{id}` | JSON changed fields | 200. Updated profile in `data`. |
| `DELETE /api/staff/{id}` | Empty | 204. Deletes the account and its documents. |
| `GET /api/profile` or `GET /api/staff/{id}` | Empty | 200. Profile in `data`. |
| `POST /api/staff/{id}/documents` | Multipart document fields and file | 201. Document in `data`. |
| `PATCH /api/staff/{id}/documents/{doc}` | JSON changed metadata, or multipart replacement as described below | 200. Updated document in `data`. |
| `DELETE /api/staff/{id}/documents/{doc}` | Empty | 204. Removes the document and its file. |
| `GET /api/staff/{id}/documents/{doc}/file` | Use the returned `view_url` with the portal cookie | 200. Inline PDF or image bytes. |

**Staff fields.** Creation requires `name`, `user_name`, `email`, `role`, `password`, and matching `password_confirmation`. Use one of the five named operations roles for role assignment. The generic `staff` role remains supported on existing accounts. Passwords need at least eight characters and at most 72 bytes. Username, email and phone must each be unique. `phone` is an optional string and can be cleared with `null`. `status` accepts `active` (default) or `inactive`. On edit, omit untouched fields and send password confirmation only when changing the password.

**Document fields.** Creation requires `name`, `type`, `issue_date`, `expiry_date`, and `file`. Use `YYYY-MM-DD` dates. Expiry must be on or after issue. Type and optional `status` are strings. Status defaults to `active`. Each upload accepts one PDF, JPEG, or PNG up to 10 MiB. For file replacement, send `POST` to the individual document endpoint with `FormData` containing `_method=PATCH`, the new `file`, and any changed metadata. Let the browser set the multipart boundary. A metadata-only PATCH keeps the existing file.

## Example profile response

```json
{
  "data": {
    "id": 12,
    "name": "Site Technician",
    "user_name": "site-tech",
    "email": "tech@example.test",
    "phone": null,
    "role": "technician",
    "status": "active",
    "added_by": 1,
    "created_at": "2026-11-29T09:00:00.000000Z",
    "updated_at": "2026-11-29T09:00:00.000000Z",
    "documents": [
      {
        "id": 4,
        "user_id": 12,
        "name": "Site permit",
        "type": "permit",
        "issue_date": "2026-01-01",
        "expiry_date": "2026-12-31",
        "status": "active",
        "added_by": 1,
        "updated_by": null,
        "created_at": "2026-11-29T09:05:00.000000Z",
        "updated_at": "2026-11-29T09:05:00.000000Z",
        "view_url": "/api/staff/12/documents/4/file"
      }
    ]
  },
  "message": "success"
}
```

An empty profile document list is `[]`. On 204, skip JSON parsing. Handle 401 as a missing or expired login, 403 as denied access, 404 as a missing record, mismatched document owner, or missing file, and 419 as a CSRF/session mismatch. A 422 response contains `message` and field-keyed `errors` arrays for form feedback.
