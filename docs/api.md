# The API: transcribing with a program

A program, for example an AI agent that reads label images, can do what a person does at the transcription form: see the projects, get a specimen that needs it, submit values, or skip.

**It transcribes as a user.** The key belongs to a user account, and everything the program submits is that user's: their level decides which fields and specimens it gets and how much its answers weigh, its validated answers count towards the next level, and it appears in the statistics and rankings like anybody else. Values go through the normal validation.

Give each program an account of its own, so that its work (and how often it is accepted or rejected) can be told apart from people's.

**Reference.** Every request and answer is also described in OpenAPI form: `/api-docs` on your platform shows it in Swagger UI, where requests can be tried with a key (they are real: a submission is saved), and `/api/v1/openapi.json` is the file for tools that read it. Neither needs a key to be read.

## Keys

Open a project and press the **key** button (or go to `/api-keys`), name the key, choose the user it acts as and the projects it works on, and press **Create key**. The key is shown **once**: copy it then.

| Who | May make keys for | On which projects |
|---|---|---|
| Root, administrators | any account (a root account only by root) | any, or every project including future ones |
| Project managers | ordinary users, and themselves | the projects they manage |

A key lets its holder submit in that user's name. Revoke it on the same page; users see and revoke the keys made for their account in their **profile**. Deleting an account removes its keys.

## Requests

The base address is `https://your-platform/api/v1`. Send the key with every request:

```
Authorization: Bearer 12|aBcD…
```

Answers are JSON. Each user may make 60 requests a minute; beyond that the answer is `429` with a `Retry-After` header.

| Request | What it does |
|---|---|
| `GET /me` | The user of the key, level, points, counts, and the projects the key works on. |
| `GET /projects` | The projects. |
| `GET /projects/{id}` | One project, with the fields this user may answer. |
| `GET /projects/{id}/next` | The next specimen that needs this user, and the fields still to answer. |
| `POST /projects/{id}/specimens/{specimen}/submissions` | Submit values. |
| `POST /projects/{id}/specimens/{specimen}/skip` | Leave fields unanswered. |

### The next specimen

`GET /projects/3/next` (add `?lang=da` for the questions and option labels in another language, and `?fields=5,9` to work on some fields only):

```json
{
  "specimen": { "id": "ENT-000123", "images": ["https://…/000123.jpg"] },
  "fields": [
    {
      "id": 5, "name": "locality", "label": "Locality",
      "question": "Where was it collected?", "instructions": "As written on the label.",
      "type": "text", "several_lines": false, "parts": null, "options": null,
      "format": null, "allows_doubt": true, "allows_deducted": false
    }
  ]
}
```

When there is nothing left to do, `specimen` is `null`.

### Submitting

```json
{
  "fields": [
    { "id": 5, "lines": [ { "value": "Boserup, Sjælland", "doubt": true } ] },
    { "id": 7, "lines": [ { "parts": { "Year": "1898", "Month": "06", "Day": "12" } } ] },
    { "id": 9, "lines": [ { "value": "H. Hansen" }, { "value": "P. Jensen" } ] },
    { "id": 11, "lines": [ { "value": "n.a." } ] }
  ]
}
```

- Each field has **lines**: one, or several when `several_lines` is true (in the order of the label).
- A field with `parts` takes `parts`, named as listed.
- A field with `options` takes one of their `value`s. With `several_options_per_line`, send `values`: a list of them.
- A date field with a `format` takes `YYYY-MM-DD`.
- `"n.a."` (the label has no such information) and `"indecipherable"` (it cannot be read) are valid answers for any field. Empty values are refused.
- `doubt` and `deducted` mean what they mean on the form; they are kept only where the field allows them.
- Type what is on the label. Values are compared as texts, so spelling matters.

Submitting a field again replaces the earlier answer. If anything in the request is wrong, nothing is saved and the answer (`422`) names each problem.

The answer (`201`) says what was saved, what is now validated, and, as the form does after submitting, where other users' pending answers differ:

```json
{
  "saved": [5],
  "validated": [],
  "differences": [ { "field_id": 5, "line": 1, "yours": "Boserup", "others": [ { "value": "Boserup, Sjælland", "users": 1 } ] } ]
}
```

### Skipping

`POST …/skip` with `{"fields": [5]}`, or with an empty body for every field of the specimen. Skipped fields are not offered to this user again for 24 hours.

## A minimal client

```python
import requests

api = "https://your-platform/api/v1"
s = requests.Session()
s.headers["Authorization"] = "Bearer " + KEY

project = s.get(f"{api}/projects").json()["projects"][0]["id"]
while True:
    work = s.get(f"{api}/projects/{project}/next").json()
    if work["specimen"] is None:
        break
    base = f"{api}/projects/{project}/specimens/{work['specimen']['id']}"
    answers = read_label(work["specimen"]["images"], work["fields"])  # your agent
    if answers:
        s.post(f"{base}/submissions", json={"fields": answers}).raise_for_status()
    unanswered = [f["id"] for f in work["fields"] if f["id"] not in {a["id"] for a in answers}]
    if unanswered:
        s.post(f"{base}/skip", json={"fields": unanswered}).raise_for_status()
```

Specimen numbers that contain characters such as spaces must be URL-encoded in the address.
