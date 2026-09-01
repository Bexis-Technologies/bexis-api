# POST /api/v1/register

Registers a new company along with its owner account, and returns an auth token.

## Request

**Headers**
- `Content-Type: application/json`
- `Accept: application/json`

**Body**
| Field | Type | Required | Notes |
|---|---|---|---|
| company_name | string | yes | Company display name; a URL slug is auto-generated from this |
| name | string | yes | Owner's full name |
| email | string | yes | Owner's email; must be unique |
| password | string | yes | Min length per validation rules |
| password_confirmation | string | yes | Must match `password` |
| industry | string | yes | |
| size | string | yes | Must match one of the allowed company size enum values (e.g. `11-50`) |
| country | string | yes | |
| job_title | string | yes | Owner's job title |

**Example**
```json
{
  "company_name": "Novaji",
  "name": "Ada Novaji",
  "email": "ada@novaji.test",
  "password": "password123",
  "password_confirmation": "password123",
  "industry": "Software",
  "size": "11-50",
  "country": "NG",
  "job_title": "Founder"
}
```

## Success response — `201 Created`

```json
{
  "success": true,
  "data": {
    "company": {
      "status": "pending",
      "slug": "novaji"
    },
    "user": {
      "email": "ada@novaji.test",
      "roles": ["company_owner"]
    },
    "token": "1|abcdef123..."
  }
}
```

## Things to test

- **Core fields required** — omit any required field → expect `422` with validation errors.
- **Duplicate email** — register the same email twice → second attempt should return `422` on the `email` field.
- **Password mismatch** — `password_confirmation` not matching `password` → `422`.
- **Invalid company size** — send a `size` value outside the allowed enum list → `422`.
- **Slug collision** — register two companies with the same `company_name` (different owner emails) → second one should get a numeric suffix appended to the slug (e.g. `novaji-1`) instead of failing.
- **Privilege fields ignored** — try sneaking in fields like `status: "active"` or `company_id: 999` in the request body → these should be silently ignored, not applied (company should still come back `pending`, and shouldn't attach to an unrelated company).
- **Rate limiting** — hit the endpoint more than 5 times in a minute from the same IP → should get throttled after the 5th attempt.

## Using the token

Save the `token` from the response and pass it as a Bearer token on authenticated routes:

```
Authorization: Bearer {token}
```