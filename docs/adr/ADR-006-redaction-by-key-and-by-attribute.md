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
