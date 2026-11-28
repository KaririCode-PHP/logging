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
