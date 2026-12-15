# The API: transcribing with a program

A program, for example an AI agent that reads label images, can do what a person does at the transcription form: see the projects, get a specimen that needs it, submit values, or skip.

**It transcribes as a user.** The key belongs to a user account, and everything the program submits is that user's: their level decides which fields and specimens it gets and how much its answers weigh, its validated answers count towards the next level, and it appears in the statistics and rankings like anybody else. Values go through the normal validation.

Give each program an account of its own, so that its work (and how often it is accepted or rejected) can be told apart from people's.

**Reference.** Every request and answer is also described in OpenAPI form: `/api-docs` on your platform shows it in Swagger UI, where requests can be tried with a key (they are real: a submission is saved), and `/api/v1/openapi.json` is the file for tools that read it. Neither needs a key to be read.

## Keys

Only administrators make keys. Go to **Admin → API keys** (`/api-keys`), name the key, choose the user it acts as and press **Create key**. The key is shown **once**: copy it then.

A key sees and does what its user can, in every project that user may work on. For a program, add a user of its own first (**Admin → Users**); such an account has no password, so nobody signs in with it, and it starts at the level chosen there.

A key lets its holder submit in that user's name. A root account's key is made only by root. **Rotate** replaces a key that was lost or may have leaked: the same name and user, a new secret, shown once; the old one stops working at once. Revoke keys on the same page; users see and revoke the keys made for their account in their **profile**. Deleting an account removes its keys.

## Requests

The base address is `https://your-platform/api/v1`. Send the key with every request:

```
Authorization: Bearer 12|aBcD…
```

`Bearer` is the standard way of sending a key (OAuth 2.0): the word, a space, the key. There are [examples](#examples) below.

Answers are JSON. Each user may make 60 requests a minute; beyond that the answer is `429` with a `Retry-After` header.

| Request | What it does |
|---|---|
| `GET /me` | The user of the key, level, points and counts. |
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

Specimen numbers that contain characters such as spaces must be URL-encoded in the address.

## Examples

In all of them, replace the address with your platform's and the key with yours. Keep a key like a password: whoever has it submits in its user's name.

### curl

```bash
API=https://your-platform/api/v1
KEY='12|your-key'   # quoted: a key contains a "|"

curl -H "Authorization: Bearer $KEY" $API/me
curl -H "Authorization: Bearer $KEY" $API/projects
curl -H "Authorization: Bearer $KEY" $API/projects/3/next

curl -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
     -d '{"fields": [{"id": 5, "lines": [{"value": "Boserup"}]}]}' \
     $API/projects/3/specimens/ENT-000123/submissions

curl -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
     -d '{"fields": [7]}' \
     $API/projects/3/specimens/ENT-000123/skip
```

The three programs below do the same: work through a project, submit what the agent can read and skip the rest, waiting when there are too many requests. Write your agent where `read_label` is.

### Python

```python
import time
from urllib.parse import quote

import requests

API = "https://your-platform/api/v1"
KEY = "12|your-key"

session = requests.Session()
session.headers["Authorization"] = f"Bearer {KEY}"


def call(method, path, **kwargs):
    while True:
        r = session.request(method, API + path, timeout=60, **kwargs)
        if r.status_code != 429:  # 429: too many requests
            r.raise_for_status()
            return r.json()
        time.sleep(int(r.headers.get("Retry-After", 60)))


def read_label(images, fields):
    """Your agent: return the answers it is sure of, such as [{"id": 5, "lines": [{"value": "Boserup"}]}]."""
    raise NotImplementedError


project = call("GET", "/projects")["projects"][0]["id"]
while True:
    work = call("GET", f"/projects/{project}/next")
    if work["specimen"] is None:
        break
    specimen = f"/projects/{project}/specimens/{quote(work['specimen']['id'], safe='')}"
    answers = read_label(work["specimen"]["images"], work["fields"])
    if answers:
        call("POST", specimen + "/submissions", json={"fields": answers})
    answered = {a["id"] for a in answers}
    unanswered = [f["id"] for f in work["fields"] if f["id"] not in answered]
    if unanswered:
        call("POST", specimen + "/skip", json={"fields": unanswered})
```

### PHP

```php
<?php

const API = 'https://your-platform/api/v1';
const KEY = '12|your-key';

function call(string $method, string $path, ?array $body = null): array
{
    while (true) {
        $wait = 60;
        $curl = curl_init(API . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . KEY, 'Content-Type: application/json'],
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$wait) {
                if (stripos($line, 'Retry-After:') === 0) {
                    $wait = (int) substr($line, 12);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $answer = curl_exec($curl);
        if ($answer === false) {
            throw new RuntimeException(curl_error($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 429) { // too many requests
            sleep($wait);
            continue;
        }
        if ($status >= 400) {
            throw new RuntimeException("$status: $answer");
        }

        return json_decode($answer, true);
    }
}

/** Your agent: return the answers it is sure of, such as [['id' => 5, 'lines' => [['value' => 'Boserup']]]]. */
function read_label(array $images, array $fields): array
{
    throw new LogicException('Write your agent here.');
}

$project = call('GET', '/projects')['projects'][0]['id'];
while (true) {
    $work = call('GET', "/projects/$project/next");
    if ($work['specimen'] === null) {
        break;
    }
    $specimen = "/projects/$project/specimens/" . rawurlencode($work['specimen']['id']);
    $answers = read_label($work['specimen']['images'], $work['fields']);
    if ($answers) {
        call('POST', "$specimen/submissions", ['fields' => $answers]);
    }
    $unanswered = array_values(array_diff(array_column($work['fields'], 'id'), array_column($answers, 'id')));
    if ($unanswered) {
        call('POST', "$specimen/skip", ['fields' => $unanswered]);
    }
}
```

### JavaScript

Node 18 or newer; save it as `agent.mjs`.

```javascript
const API = "https://your-platform/api/v1";
const KEY = "12|your-key";

async function call(path, body) {
  for (;;) {
    const r = await fetch(API + path, {
      method: body ? "POST" : "GET",
      headers: { Authorization: `Bearer ${KEY}`, "Content-Type": "application/json" },
      body: body && JSON.stringify(body),
    });
    if (r.status === 429) { // too many requests
      const wait = Number(r.headers.get("Retry-After") ?? 60);
      await new Promise((done) => setTimeout(done, wait * 1000));
      continue;
    }
    if (!r.ok) throw new Error(`${r.status}: ${await r.text()}`);
    return r.json();
  }
}

// Your agent: return the answers it is sure of, such as [{ id: 5, lines: [{ value: "Boserup" }] }].
async function readLabel(images, fields) {
  throw new Error("Write your agent here.");
}

const project = (await call("/projects")).projects[0].id;
for (;;) {
  const work = await call(`/projects/${project}/next`);
  if (work.specimen === null) break;
  const specimen = `/projects/${project}/specimens/${encodeURIComponent(work.specimen.id)}`;
  const answers = await readLabel(work.specimen.images, work.fields);
  if (answers.length) await call(`${specimen}/submissions`, { fields: answers });
  const answered = new Set(answers.map((a) => a.id));
  const unanswered = work.fields.map((f) => f.id).filter((id) => !answered.has(id));
  if (unanswered.length) await call(`${specimen}/skip`, { fields: unanswered });
}
```
