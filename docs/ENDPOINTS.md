# Logophilia API — Endpoint Reference

All paths are relative to the API base URL. Requests and responses use JSON
unless the endpoint streams a file.

## Authentication

Every request must include the API key header:

```http
X-Api-key: <key>
```

Accepted keys:

- the website key (`HTTP_X_API_KEY` in `.env`);
- the current app key (first entry of `API_APP_KEYS`);
- a stale app key, but **only** on `GET /` for the key-rotation handshake.

Authentication failures:

| Status | Body |
|---|---|
| `401` | `{"status":"error","message":"UNAUTHORIZED: API KEY IS MISSING."}` |
| `403` | `{"status":"error","message":"FORBIDDEN: INVALID API KEY."}` |

## CORS and native clients

Browser requests must come from an allowed origin or referer:

- `https://logophilia.eu`
- `https://www.logophilia.eu`

Preflight `OPTIONS` requests return `204 No Content`.

Native clients may send the reserved header:

```http
X-Client: eu.logophilia.hermes
```

That bypasses the CORS/referer checks. Authentication and rate limiting still
apply.

## Rate limiting

`POST` endpoints are limited to **4 requests per hour per client IP and route**.

When the limit is exceeded:

```http
HTTP/1.1 429 Too Many Requests
Retry-After: <seconds>
```

```json
{"status":"error","message":"TOO MANY REQUESTS. PLEASE TRY AGAIN LATER."}
```

## Common response shape

```json
{
  "message": "Human-readable message.",
  "status": "success"
}
```

Errors use `"status": "error"`. Error messages are uppercased by the API.

Other common statuses:

| Status | Meaning |
|---|---|
| `404` | Unknown route, or download file not found |
| `405` | Method not permitted for the route |
| `500` | Unexpected server error, or mail delivery failure |

Unknown route:

```json
{"message":"ROUTE NOT DEFINED.","status":"error"}
```

---

## `GET /`

Returns the API greeting. This is also the key-rotation endpoint for the mobile
app.

### Response — `200`

```json
{
  "message": "Welcome to Logophilia API.",
  "status": "success"
}
```

If the request authenticates with a **stale app key**, the response also
includes the current app key:

```json
{
  "message": "Welcome to Logophilia API.",
  "status": "success",
  "usha": "<current app key>"
}
```

Holders of the current app key, the website key, or no key never receive
`usha`.

### Non-GET request

Unlike other routes, a non-`GET` greeting does not return `405`:

```json
{
  "message": "This is Logophilia API, and you're very pushy.",
  "status": "partial success"
}
```

---

## `GET /freeloot`

Returns the downloadable file manifest.

### Response — `200`, files present

```json
{
  "message": "Here is your free loot!",
  "freeloot": [
    {
      "name": "example.epub",
      "size": 12345,
      "sha256": "<hex digest>"
    }
  ],
  "status": "success"
}
```

### Response — `200`, empty manifest

An empty folder is a success, not an error:

```json
{
  "message": "This is the end of the world as we know it: there is no free loot!",
  "freeloot": [],
  "status": "success"
}
```

Hidden files, `.hash` files, `.sent` counter files, and symlinks are excluded
from the manifest.

### Errors

| Status | Meaning |
|---|---|
| `405` | Method is not `GET` |

---

## `GET /download`

Streams a file from the downloads directory.

### Query parameters

| Parameter | Required | Description |
|---|---|---|
| `fileName` | yes | Name of a file from the freeloot manifest |

### Response — `200`

Binary file stream with:

```http
Content-Type: application/octet-stream
Content-Disposition: attachment; filename="<fileName>"
Content-Length: <bytes>
```

Successful downloads increment a per-channel counter beside the file:

- `.web.sent` for website clients;
- `.app.sent` for marked native clients.

### Errors

| Status | Meaning |
|---|---|
| `404` | File missing, hidden, a sidecar, or otherwise invalid |
| `405` | Method is not `GET` |

Invalid and missing names deliberately share the same `404` response so the
download directory cannot be probed.

---

## `POST /contact`

Sends a contact-form message.

### Form fields

| Field | Required | Notes |
|---|---|---|
| `email` | yes | Must pass DNS/SMTP verification |
| `message` | yes | Minimum 10 characters |
| `consent` | no | Included in the notification email |

### Response — `200`

```json
{
  "message": "Message sent successfully.",
  "status": "success"
}
```

### Errors

| Status | Meaning |
|---|---|
| `422` | Missing email/message, too-short message, invalid email address, unknown domain, or rejected mailbox |
| `500` | `mail()` failed |
| `405` | Method is not `POST` |
| `429` | Rate limit exceeded |

---

## `POST /newsletter`

Submits a newsletter subscription notification.

### Form fields

| Field | Required | Notes |
|---|---|---|
| `email` | yes | Must pass DNS/SMTP verification |
| `consent` | no | Included in the notification email |

### Response — `200`

```json
{
  "message": "You are subscribed to the Logophilia newsletter.",
  "status": "success"
}
```

### Errors

| Status | Meaning |
|---|---|
| `422` | Missing or invalid email address |
| `500` | `mail()` failed |
| `405` | Method is not `POST` |
| `429` | Rate limit exceeded |

---

## `POST /submission`

Accepts exactly one manuscript file and notifies the administrator by email.

### Request

`multipart/form-data` with exactly one file field. Constraints:

- exactly one file;
- non-empty;
- maximum **10 MB**.

The stored filename is `<sha256-of-content>-<original-extension>`, so the same
content uploaded twice overwrites the same stored file.

### Response — `200`

```json
{
  "message": "Manuscript submission processed successfully.",
  "status": "success"
}
```

### Errors

| Status | Body / meaning |
|---|---|
| `400` | `EXACTLY ONE FILE EXPECTED.` |
| `400` | `FILE TOO LARGE` |
| `400` | `FILE PARTIALLY UPLOADED` |
| `400` | `NO FILE UPLOADED` |
| `400` | `UPLOAD FAILED` |
| `400` | `EMPTY FILE NOT PERMITTED.` |
| `400` | `FILE EXCEEDS 10 MB LIMIT.` |
| `500` | `FAILED TO SAVE FILE` |
| `500` | `MANUSCRIPT UPLOADED, BUT THE NOTIFICATION COULD NOT BE SENT.` |
| `405` | Method is not `POST` |
| `429` | Rate limit exceeded |

If the notification mail fails, the file has already been stored. A retry with
the same content overwrites the same hash-named file rather than creating a
duplicate.

---

## Example requests

```sh
API_BASE="https://example.invalid/api"
API_KEY="<key>"

# Greeting
curl -H "X-Api-key: $API_KEY" "$API_BASE/"

# Manifest
curl -H "X-Api-key: $API_KEY" "$API_BASE/freeloot"

# Download
curl -OJ -H "X-Api-key: $API_KEY" \
  "$API_BASE/download?fileName=example.epub"

# Contact
curl -H "X-Api-key: $API_KEY" \
  -d "email=reader@example.com" \
  -d "message=Hello from the API documentation." \
  -d "consent=yes" \
  "$API_BASE/contact"

# Newsletter
curl -H "X-Api-key: $API_KEY" \
  -d "email=reader@example.com" \
  -d "consent=yes" \
  "$API_BASE/newsletter"

# Submission
curl -H "X-Api-key: $API_KEY" \
  -F "manuscript=@manuscript.pdf" \
  "$API_BASE/submission"
```
