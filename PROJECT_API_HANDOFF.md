# MSM project API handoff

Create the working record in the ERP. Its numeric `id` is immediately usable throughout the workspace. Open **Publish to website** inside that project to submit an independent website version. The ERP name and work status can change while the public title and public status stay as published.

## Access and routes

| Role | Read ERP | Create or edit ERP | Open or save publication | Read website |
| --- | --- | --- | --- | --- |
| Active `admin`, `management` | Yes | Yes | Yes | Yes |
| Active `supervisor` | Yes | — | Yes | Yes |
| Active `technician`, `hse_engineer`, `store_keeper`, legacy `staff` | Yes | — | — | Yes |
| Visitor | — | — | — | Yes |

The workspace role list lives in `config/operationPortal.php` under `internal_project_roles`. Read access applies across projects without an assignment. Workspace routes use the existing portal cookie. Send credentials and `Accept: application/json`. For writes, send the session CSRF token in `X-CSRF-TOKEN`.

| Method and path | Request | Success |
| --- | --- | --- |
| `POST /api/operations/projects` | JSON operational fields | 201 with the ERP project |
| `GET /api/operations/projects` | Optional `?page=1` | 200 with workspace rows, newest ID first |
| `GET /api/operations/projects/{id}` | Empty | 200 with ERP fields, `systems` and `progress_images` |
| `PATCH /api/operations/projects/{id}` | JSON changed operational fields | 200 with updated ERP project |
| `POST /api/operations/projects/{id}/finish` | JSON with required `finish_date` in `YYYY-MM-DD` format | 200 with the ERP project, its `finished` status and finish date. Admin and management only. |
| `GET /api/operations/projects/{id}/publish` | Empty | 200 with `{"data":null,"message":"success"}` before first publication, otherwise the saved publication form |
| `POST /api/operations/projects/{id}/publish` | Multipart for files, JSON for text or existing-image metadata | 200 with the saved form for both first publication and subsequent saves |
| `GET /api/projects` | Anonymous, optional `?page=1` | 200 with published summaries, featured first, then ascending sort order and ID |
| `GET /api/projects/{id}` | Anonymous, numeric ERP ID | 200 with published detail, 404 for unpublished, deleted or unknown projects |

Both lists paginate 25 rows at a time. Rows are under `data.data`. Use `data.current_page`, `data.last_page` and `data.total` for navigation. Successful single-record responses use `{data, message}`.

## Operational form

| Key | Validation |
| --- | --- |
| `name` | Required on create, nonempty string, max 255. Optional on PATCH, same validation if supplied. |
| `location` | Optional string, max 16,000 |
| `client_name`, `main_contractor_name` | Optional strings, max 255 each |
| `start_date` | Optional calendar date in `YYYY-MM-DD` format. May be null if the start date is unknown. |
| `status` | `ongoing` or `finished`. Defaults to `ongoing` on create. |
| `finish_date` | Required when marking a project finished. Use `YYYY-MM-DD`, on or after the known start date. Ongoing projects have a null finish date. |
| `description`, `scope_of_work` | Optional operational text |

Omit untouched keys on PATCH. Send `null` to clear optional text. Publication fields and uploads on this form return 422. `is_published` and the audit fields in ERP responses are server-owned. Keep image controls in the publication form.

In the ERP create/edit form, show a finish-date picker when the user selects **Finished**. On the ERP project detail page, the **Finish project** action takes the selected date and sends, for example, `POST /api/operations/projects/42/finish` with `{"finish_date":"2026-11-29"}`. The response has the same shape as ERP detail. Repeating the same request keeps the same date. A manager or admin can correct the date with PATCH. Setting the status back to `ongoing` clears the finish date. The website's separately edited display status stays as published.

## Publication form

On first open, the frontend may prefill public copy from the ERP for the publisher to review. On subsequent opens, load the saved publication. Omitted keys retain their saved values. Sending `null` clears nullable text.

| Key | Validation and behavior |
| --- | --- |
| `title` | Required on first publication. Nonempty string up to 255 when supplied on edit. Returned as `title` to the editor and `name` to visitors. |
| `summary`, `location` | Optional public strings, max 16,000 each |
| `description`, `scope_of_work` | Optional public text |
| `client_name`, `main_contractor_name`, `status` | Optional public strings, max 255 each. The publisher decides what to disclose. |
| `slug` | Nullable, unique across projects, max 255 ASCII letters, digits, dashes or underscores. Visitor detail uses the numeric ID. |
| `is_featured` | Boolean, defaults to false. Send true/false in JSON or `1`/`0` in multipart. |
| `sort_order` | Integer from 0 to 4,294,967,295 inclusive. Defaults to 0. |
| `cover` | Upload a readable JPEG, PNG or WebP up to 10 MiB. Required on first publication unless the project already has a cover. Optional on edit, including edits to migrated listings without covers. |
| `cover_alt_text` | Required with every new or replacement cover. Nonempty string, max 255. Send by itself to edit an existing cover's alt text. |
| `gallery` | Optional ordered list. Omit to retain the gallery. Send the full desired list to change membership or order. Send JSON `[]` to clear. Each item requires exactly one of `id` (current gallery image on this project, used once) or `file` (same rules as cover). Optional nullable `alt_text` up to 255 and `caption` up to 16,000. |
| `systems` | Optional ordered list of public equipment specifications. Each item requires nonempty `discipline` up to 255. Optional nullable `system_type` and `manufacturer` up to 255, and nullable numeric `capacity_tr` from 0 to 99,999,999.99 with up to two decimals. Omit to retain, or send `[]` to clear. |

For multipart gallery uploads, use keys such as `gallery[0][file]` and `gallery[0][alt_text]`. To retain and reorder a previous entry, send `gallery[1][id]`. Public system keys use the same bracket notation, for example `systems[0][discipline]`. The app's per-image limit also requires the host's upload and total POST limits to accommodate the request.

Use `profile_image.url`, `detail_images[].url` and `public_progress_images[].url` as image sources. A relative legacy URL resolves against the API origin. New filenames are server-generated. Render the returned alt text. `profile_image` can be null for a migrated listing. `public_progress_images` contains only previously approved progress photos and is read-only on this form. Internal addresses, audit IDs, system notes and private progress images are excluded from visitor responses.

The public list contains `id`, `name`, `slug`, `summary`, `location`, `client_name`, `main_contractor_name`, `status`, `published_at`, `is_featured`, `sort_order` and `profile_image`. Public detail adds `description`, `scope_of_work`, `systems`, `detail_images` and `public_progress_images`. Previously published values for `city`, `area`, `project_type` and `building_configuration` may appear on migrated listings as read-only fields.

## Three complete requests

The examples use the existing signed-in browser session, same-origin API paths, and the helper below. In a cross-origin frontend use the configured API origin. IDs, times and generated filenames in the responses are illustrative.

```js
const session = await fetch('/api/auth/csrf', {
  credentials: 'include', headers: { Accept: 'application/json' }
});
const { csrf_token } = await session.json();

async function saveProjectForm(path, body) {
  const multipart = body instanceof FormData;
  const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf_token };
  if (!multipart) headers['Content-Type'] = 'application/json';
  const response = await fetch(path, {
    method: 'POST', credentials: 'include', headers,
    body: multipart ? body : JSON.stringify(body)
  });
  const result = await response.json();
  if (!response.ok) throw result;
  return result;
}
```

### 1. Create the ERP project

```js
const created = await saveProjectForm('/api/operations/projects', { name: 'WH-042', start_date: '2026-11-01' });
const publicationPath = '/api/operations/projects/' + created.data.id + '/publish';
```

**201 Created**

```json
{
  "data": {
    "id": 42,
    "name": "WH-042",
    "location": null,
    "client_name": null,
    "main_contractor_name": null,
    "description": null,
    "scope_of_work": null,
    "status": "ongoing",
    "start_date": "2026-11-01",
    "finish_date": null,
    "is_published": false,
    "published_at": null,
    "created_by": 3,
    "updated_by": null,
    "published_by": null,
    "created_at": "2026-11-29T09:00:00.000000Z",
    "updated_at": "2026-11-29T09:00:00.000000Z",
    "systems": [],
    "progress_images": []
  },
  "message": "Project created."
}
```

### 2. Publish with a cover

Read the selected file from the publication form's `<input type="file" name="cover">`. Let the browser set the multipart boundary.

```js
const form = new FormData();
form.set('title', 'Dubai distribution warehouse');
form.set('summary', 'Installation of the warehouse cooling system.');
form.set('description', 'The team installed and commissioned the cooling equipment.');
form.set('location', 'Dubai');
form.set('slug', 'dubai-warehouse');
form.set('is_featured', '1');
form.set('sort_order', '2');
form.set('cover', document.querySelector('input[name="cover"]').files[0]);
form.set('cover_alt_text', 'East elevation of the completed warehouse');
const published = await saveProjectForm(publicationPath, form);
```

**200 OK**

```json
{
  "data": {
    "id": 42,
    "title": "Dubai distribution warehouse",
    "slug": "dubai-warehouse",
    "summary": "Installation of the warehouse cooling system.",
    "location": "Dubai",
    "client_name": null,
    "main_contractor_name": null,
    "status": null,
    "published_at": "2026-11-29T10:00:00.000000Z",
    "is_featured": true,
    "sort_order": 2,
    "profile_image": {
      "id": 7,
      "project_id": 42,
      "path": "projects/42/publication/cover-example.jpg",
      "alt_text": "East elevation of the completed warehouse",
      "url": "http://localhost:8000/storage/projects/42/publication/cover-example.jpg"
    },
    "description": "The team installed and commissioned the cooling equipment.",
    "scope_of_work": null,
    "systems": [],
    "detail_images": [],
    "public_progress_images": []
  },
  "message": "Publication saved."
}
```

### 3. Edit the live publication

After loading the saved form with `GET`, submit only the changed fields. This request keeps the cover, gallery, original publication time and ERP project name.

```js
const edited = await saveProjectForm(publicationPath, {
  title: 'Dubai logistics warehouse', is_featured: false
});
```

**200 OK**

```json
{
  "data": {
    "id": 42,
    "title": "Dubai logistics warehouse",
    "slug": "dubai-warehouse",
    "summary": "Installation of the warehouse cooling system.",
    "location": "Dubai",
    "client_name": null,
    "main_contractor_name": null,
    "status": null,
    "published_at": "2026-11-29T10:00:00.000000Z",
    "is_featured": false,
    "sort_order": 2,
    "profile_image": {
      "id": 7,
      "project_id": 42,
      "path": "projects/42/publication/cover-example.jpg",
      "alt_text": "East elevation of the completed warehouse",
      "url": "http://localhost:8000/storage/projects/42/publication/cover-example.jpg"
    },
    "description": "The team installed and commissioned the cooling equipment.",
    "scope_of_work": null,
    "systems": [],
    "detail_images": [],
    "public_progress_images": []
  },
  "message": "Publication saved."
}
```

## Errors and rollout

Show field-keyed `errors` for 422, including indexed keys such as `gallery.0.file`. A validation error or failed upload preserves the previous publication and images. A storage write failure returns 500. Handle 401 as an expired or missing login, 403 as denied access, 404 as unavailable, 413 as an oversized request and 419 as an expired CSRF session.

Run `php artisan migrate` during deployment and `php artisan storage:link` for Laravel's local public disk. Set `APP_URL` to the browser-accessible API origin. The work-status migration maps existing `finished`, `completed`, `closed` and `done` statuses to `finished` (ignoring case and surrounding spaces). All other historical statuses become `ongoing`. Existing dates remain unknown until entered. The publication data and audit are independent. Run `php artisan test --filter=Project` for workflow and migration verification.

The ready-to-use frontend implementation prompt is in [PROJECT_FRONTEND_PROMPT.md](PROJECT_FRONTEND_PROMPT.md).
