# FRONTEND HANDOFF

All routes below are relative to `/api`. Requests and errors use the visitor form's camelCase field names. Staff responses and catalog settings use snake_case, consistent with the portal API.

## Routes

| Method | Path | Caller and result |
| --- | --- | --- |
| GET | `/rfq-services` | Public. Active options ordered by `sort_order`, then `key`. |
| POST | `/rfqs` | Guest or signed-in visitor. Multipart form, 201 acknowledgement. |
| GET | `/operations/rfqs?page=1` | Inbox roles. Newest first, 25 rows per page. |
| GET | `/operations/rfqs/{id}` | Inbox roles. Full quotation and attachment metadata. |
| PATCH | `/operations/rfqs/{id}` | Inbox roles. Send `{"reviewed":true}`. Returns the full detail with the first review timestamp. |
| GET | `/operations/rfqs/{id}/attachments/{attachmentId}` | Inbox roles. Downloads the file. |
| GET | `/operations/settings/rfq-services` | Service editors. All active and inactive services in display order. |
| POST | `/operations/settings/rfq-services` | Service editors. Creates one service, 201. |
| PATCH | `/operations/settings/rfq-services/{key}` | Service editors. Updates the supplied fields, 200. |
| GET | `/auth/csrf` | Guest or signed-in caller. Returns the current session's `csrf_token`. |
| GET | `/user` | Signed-in caller. Includes the boolean `can_edit_rfq_services`. |

## Cookies and permissions

1. Use the existing portal API origin and send `Accept: application/json`. In browser fetch calls use `credentials: "include"` to obtain and retain cookies, including for guests.
2. Before submitting, fetch `GET /auth/csrf`. Read `csrf_token` from the JSON body. Send that value in `X-CSRF-TOKEN` with the same session cookie on POST and PATCH. Let the browser generate the multipart Content-Type and boundary for FormData.
3. For staff, use the existing challenge/login flow with `/admin/login` or `/operations/login`. Login regenerates the session. Fetch `/auth/csrf` again after login and use the new token for writes. Protected reads, downloads, and writes use the HttpOnly `msm-operation-portal` cookie. On 419 fetch a fresh token in the same session before retrying.
4. Active `admin`, `management`, and `supervisor` accounts share one inbox. Read `GET /user` after login and use **`can_edit_rfq_services`** to show catalog settings. Both that field and the settings endpoints use the `edit-rfq-services` gate. The owner can edit **`rfq_service_editor_roles` in `config/operationPortal.php`**, whose default is `['admin']`. Rebuild the configuration cache with `php artisan config:cache` if the installation caches config. The inbox gate is independent. Protected requests without the portal cookie receive 401. Inactive accounts and roles without the required permission receive 403 for existing resources.

## Visitor form

Display each `label` and submit its `key` as `requiredService`. A freshly seeded `GET /rfq-services` returns:

```json
{
  "data": [
    {"key":"hvac-ventilation","label":"HVAC & Ventilation"},
    {"key":"plumbing-sanitary","label":"Plumbing & Sanitary"},
    {"key":"electrical-works","label":"Electrical Works"},
    {"key":"technical-finishing","label":"Technical & Finishing Works"}
  ],
  "message":"success"
}
```

| Field | Requirement |
| --- | --- |
| `fullName`, `companyName`, `projectName`, `projectLocation` | Required strings, up to 255 characters each. |
| `email` | Required email address, up to 255 characters. |
| `mobileNumber` | Required string, up to 50 characters. Preserve leading zeros, country codes, and spacing. |
| `requiredService` | Required, exact active key, up to 80 characters. |
| `expectedStartDate` | Optional date, `YYYY-MM-DD`. |
| `scopeDescription`, `message` | Optional independent text fields, up to 16,000 characters each. |
| `attachments[]` | Optional. Repeat once per file. Up to 3 PDF, JPEG, or PNG files, at most 5 MiB (5,242,880 bytes) each. The server checks content type and filename extension. |

**Two-file multipart example.** Run in Bash with curl, jq, and two existing files named `brief.pdf` and `site.png` in the current directory. Set `API` to the backend API base for another environment.

```bash
API=http://localhost:8000/api
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
token=$(curl -fsS -c "$jar" -H 'Accept: application/json' "$API/auth/csrf" | jq -er '.csrf_token')
curl -sS -b "$jar" -H 'Accept: application/json' -H "X-CSRF-TOKEN: $token" \
  -F 'fullName=Mona Ali' -F 'companyName=Example Co' -F 'email=mona@example.test' \
  -F 'mobileNumber=0020 010 1234' -F 'projectName=Workshop' -F 'projectLocation=Cairo' \
  -F 'requiredService=hvac-ventilation' -F 'expectedStartDate=2027-02-01' \
  -F 'scopeDescription=Install an exhaust fan.' -F 'message=Please call before visiting.' \
  -F 'attachments[]=@brief.pdf;type=application/pdf' -F 'attachments[]=@site.png;type=image/png' \
  "$API/rfqs"
```

Success returns HTTP 201 with `{"data":{"id":42},"message":"Quotation received."}`. The quota is five submission attempts per IP per minute. A 429 includes `Retry-After` in seconds. A request rejected by the web server or PHP for exceeding the request body limit can return 413 before field validation.

An unknown key, or one deactivated since the visitor opened the form, returns HTTP 422:

```json
{"message":"Please select an available service.","errors":{"requiredService":["Please select an available service."]}}
```

Reload the options and let the visitor pick again while retaining the other fields and files. For other 422s, display messages from `errors` by field. `attachments` identifies a collection error and `attachments.0` identifies the first file.

## Inbox and downloads

The list uses Laravel's paginator inside the API's `data` envelope. Read rows from `data.data`. Request another page with `?page=N`. Ordering is descending by creation time and then ID. This example shows the row and pagination fields a list view needs. Laravel also supplies page URLs, `path`, and `links`.

```json
{
  "data":{
    "current_page":1,"per_page":25,"last_page":1,"total":1,"from":1,"to":1,
    "next_page_url":null,"prev_page_url":null,
    "data":[{
      "id":42,"full_name":"Mona Ali","company_name":"Example Co","project_name":"Workshop",
      "service_key":"hvac-ventilation","service_label":"HVAC & Ventilation",
      "reviewed_at":null,"created_at":"2026-11-30T09:00:00.000000Z"
    }]
  },
  "message":"success"
}
```

The detail and successful review responses have the same shape. `reviewed_at` is null until the first review. Repeating a review preserves that timestamp for every user. Render the stored `service_label` even if the current catalog label has changed.

```json
{
  "data":{
    "id":42,"full_name":"Mona Ali","company_name":"Example Co","email":"mona@example.test",
    "mobile_number":"0020 010 1234","project_name":"Workshop","project_location":"Cairo",
    "service_key":"hvac-ventilation","service_label":"HVAC & Ventilation","expected_start_date":"2027-02-01",
    "scope_description":"Install an exhaust fan.","message":"Please call before visiting.",
    "reviewed_at":"2026-11-30T09:05:00.000000Z","created_at":"2026-11-30T09:00:00.000000Z",
    "updated_at":"2026-11-30T09:05:00.000000Z",
    "attachments":[
      {"id":7,"name":"brief.pdf","size":43650,"download_url":"/api/operations/rfqs/42/attachments/7"},
      {"id":8,"name":"site.png","size":80210,"download_url":"/api/operations/rfqs/42/attachments/8"}
    ]
  },
  "message":"success"
}
```

Use `download_url` against the backend origin. It already includes `/api`. Sizes are in bytes. A successful credentialed GET streams binary bytes with `Content-Disposition: attachment`, the saved filename, `application/octet-stream`, and private/no-store cache headers. An attachment belonging to a different quotation, or a missing file, returns 404.

## Catalog settings

POST requires a unique lowercase ASCII key made of letters or digits with optional single hyphens between groups, a nonempty `label` of at most 255 characters, and an integer `sort_order` from 0 to 4294967295. `is_active` defaults to true. Example creation body: `{"key":"fire-alarm","label":"Fire alarms","sort_order":50,"is_active":true}`.

PATCH accepts any subset of `label`, `sort_order`, and `is_active`. The key is immutable. Smaller sort orders appear first and ties sort by key. To deactivate or reactivate an entry, send `{"is_active":false}` or `{"is_active":true}`.

For example, PATCH `/operations/settings/rfq-services/hvac-ventilation` with `{"label":"HVAC Systems","sort_order":5}` returns HTTP 200:

```json
{
  "data":{
    "key":"hvac-ventilation","label":"HVAC Systems","sort_order":5,"is_active":true,
    "created_at":"2026-11-30T08:00:00.000000Z","updated_at":"2026-11-30T10:00:00.000000Z"
  },
  "message":"Service updated."
}
```

Settings GET returns an array of those records, including inactive entries. Creation returns one record and the message `Service created.`.

## Installation and verification

Run these commands from the backend root. The catalog seeder inserts missing defaults and preserves existing labels, positions, activation flags, and custom entries.

```bash
php artisan migrate
php artisan db:seed --class=RfqServiceSeeder
```

Both commands ran successfully against the local MySQL database. A read-back verified all four published services in the requested order. `php artisan route:list --path=rfq -vv` listed all nine RFQ routes.

`php artisan test --compact --filter=RfqApiTest` passed all 7 feature tests and 189 assertions with the repository's SQLite test configuration. Coverage includes the guest session and CSRF exchange, two-file storage, partial-write cleanup, file validation, throttling, settings permissions, reseeding, historical labels, scoped downloads, pagination, and shared idempotent review.

`php artisan test --compact` ran before and after implementation. Baseline: 24 of 29 passed. Final: 31 of 36 passed, 525 assertions. The same four failures and one error in `AuthApiTest` reference the previous login route, bearer authentication, and the `username` column.
