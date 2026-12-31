# ADR-006: Redaction by Key Name and by Attribute

## Status

Accepted — V4.0.0

## Date

2026-11-28

## Context

Applications log request data, entities and exceptions; passwords,
tokens, card numbers and tax IDs ride along. In the 4.0 tarball,
`SanitizationProcessor` compared lower-cased keys with an exact list, so
`user_password`, `X-Api-Key` and `client_secret` were written in clear;
its docblock promised that it honoured `#[SensitiveField]`, which
nothing read; and objects in the context were written later by the
normalizer with every public property.

### Prior Art

- Monolog `PsrLogMessageProcessor` and community redaction processors.
- OWASP Logging Cheat Sheet (data to exclude); OWASP ASVS 5.0 V16.2.5.
- PHP's `#[\SensitiveParameter]`, which hides arguments from stack traces.
- LGPD art. 46 (security of personal data).

## Decision

- `SanitizationProcessor` normalises keys — lower case, separators
  removed — and redacts a value when its key ends with a sensitive name:
  password, passwd, pwd, passphrase, secret, token, apikey,
  authorization, cookie, sessionid, privatekey, credential(s),
  creditcard, cardnumber, cvv, ssn, cpf, cnpj. Names too short to match
  by ending (auth, pin, rg) match whole keys. Additional names are
  normalised the same way. It walks nested arrays of context and extra
  and replaces nesting deeper than 32 whole, which also stops reference
  cycles. An entry with nothing to redact is returned as it was.
- `#[SensitiveField]` marks a property; `ContextNormalizer` writes its
  `replacement` in place of the value when it writes an object. Only
  public properties are ever written.
- Delivery failures name classes and never repeat the message of what
  was thrown, which may hold entry data (ADR-002); frames never include
  arguments.

## Consequences

### Positive

- Common spellings of secrets are caught without listing each variant;
  objects carry their own redaction.

### Negative

- Matching by ending redacts some harmless keys (`page_token`) and
  misses secrets under unrelated names or inside messages; the
  application still decides what it logs.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Exact names only (the tarball) | misses the most common spellings |
| Match names anywhere in the key | "tokenizer" and "author" would be redacted |
| Redact by value patterns (card numbers, JWTs) | costly on every entry and prone to both misses and false hits; left to applications |

## References

- OWASP Logging Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html
- OWASP ASVS 5.0 V16.2.5; CWE-532.
- KaririCode Specification V4.3.3 §21.
- ADR-002, ADR-005.

## Amendment — 5.3.0 (2026-12-28)

The redaction covers what 5.2.0 left open:

- The context of one entry, and its extra fields, are each read and written up to
  10,000 items, counting every level. `ContextNormalizer` counts the frames and
  the causes of exceptions as well, and then writes `[max items reached]`.
  `SanitizationProcessor` puts its marker in place of the nested values after
  them.
- A sensitive key is redacted also in an array that an object holds, at every
  level.
- The names that an application gives to `SanitizationProcessor` apply inside
  objects. When it gives any, an object that holds a sensitive name, or that
  refers back to itself, goes on as an array of its public data, with its class
  under `__class`.

5.2.0 wrote all of this as it was. KaririCode Specification 4.11.0 §32.3 does not
allow a minor version to narrow what it accepts, and makes no exception for
security. These are therefore exceptions of this package, and the README names
them under *Compatibility*. They do not wait for 6.0, because until then one log
entry could take the memory of a process, and a secret inside an object could be
written. The limit is fixed: an application logs a part of a larger context. A
processor that needs the object runs before `SanitizationProcessor`, and a
handler takes the array as well.

## Amendment — 5.4.0 (2026-12-31)

The limit of 10,000 items held for what was written, and not for the memory that it
took to get there. The redaction went through every item of a list and copied the
list to put its marker in place of the later ones. For an object, it and the
formatter had PHP make an object of reflection for each field. An application that
logged the body of a request could therefore lose the process: with 5.3.0 and the
limit of 128 MB, a body of 1.1 MB was enough.

- An array with more items is cut after 10,003 of them, before anything else reads
  it. Three more than a record has stay: one because the formatter writes
  `[max items reached]` in its place, one because the exception of an entry is written
  also where the limit falls on it, and one because the class of an object is no item.
  A record would leave out the next field without a word otherwise.
- The fields of a `stdClass` are read one by one, without reflection, up to the same
  number. `json_decode()` makes such objects, with as many fields as a client sends.
  An object of another class is still read by reflection, because its author chose the
  properties. This does not hold for a class with `#[AllowDynamicProperties]` that an
  application fills with the names that a client sent, nor for a `stdClass` that a cast
  made of an array which the application keeps: the two share their fields, and PHP
  copies all of them before it gives the first one.
- `SanitizationProcessor` replaces an object with more than 10,000 fields by what it
  read of it, since a field that it did not read may have a sensitive name.
- The cut is made for each array and object by itself. A field after a long list,
  such as a request ID, still reaches the handlers.
- The value under `exception` has 10,000 items of its own where the others leave too
  few, in the redaction and in the formatters. In 5.3.0, a body of 10,000 items before
  it took its place: the samplers did not find the exception by which they keep an
  entry, and the record did not say what failed. A client could hide its own failed
  request that way (CWE-223). Where the limit falls on the exception, the field after it
  has the mark.
- `LogEntry::interpolatedMessage()` looks up the values that the message names. It
  fills the first 100 placeholders that have one, with up to 10,000 characters of each.
  An error message can hold text of a client, such as the name of an unknown field, and
  this text can repeat a placeholder for a long value of the same request. With 5.3.0,
  32 KB were enough to end a process.

For a body with 300,000 items in one list or object, a log call adds up to 6 MB to the
memory of the process, and as much for one with ten times as many. The worst body that
was tried has 20,000 fields at each of 40 levels, once under `exception` and once beside
it: decoded, it takes 286 MB, and a log call adds 65 MB. A record has 10,000 items, so it
stays the same, except that the exception is always in it, and that a placeholder is not
filled from a field that was cut. A handler of an application gets no more than 10,003
items of one array, which the README names under *Compatibility*.

| Alternative | Why not |
|---|---|
| Copy only what changes | one copy of the list is left, and a body of 8 MB can hold a list whose copy takes 67 MB |
| Cut the whole context where the 10,000 items end | the fields after a long list would no longer reach the handlers |
| Replace a longer array by the marker | hides the items that a record had until now |
| Count the items of the exception before the others | cuts a body that is written whole now |
| Put the exception first in the context | changes the order of the fields in every record |
| Let the samplers choose before the processors run | a sampler of an application would get the entry before the redaction |
