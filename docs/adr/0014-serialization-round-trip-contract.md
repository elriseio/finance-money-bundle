---
project_slug: finance-money-bundle
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
doc_slug: adr_0014_serialization_round_trip_contract
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0003, adr_0004, adr_0008, adr_0010, adr_0012]
tags: [serialization, json, round_trip, contract, public_api, format]
---

# ADR-0014: Serialization Round-Trip Contract for `Money::jsonSerialize`

## Status

Proposed (target: accepted at end of Wave 5, paired with the
first serializer sub-package release).

## Context

`Money::jsonSerialize(): array` already exists and returns
`{'amount': string, 'currency': string}`. The shape is
documented in the interface (`src/Contract/MoneyInterface.php`)
and exercised in `tests/Unit/Money/FormatAndSerializeTest.php`.
But the contract has three holes that prevent it from being a
durable inter-process format:

1. **No canonical encoding for the amount.** The current
   implementation returns whatever `Decimal\Decimal` produces
   through `canonicalString()`. That string is correct for the
   in-memory representation but the JSON shape does not
   advertise which `scale()` the consumer should reconstruct.
2. **No round-trip identity guarantee.** A consumer that
   `json_encode($m)->json_decode()::of(amount, currency)` may
   or may not equal the original `Money`, depending on how
   the consumer interprets the amount string and whether the
   trailing zeros were preserved.
3. **No MessagePack / Protobuf / gRPC equivalent.** The same
   contract hole exists for every binary format that the
   serializer sub-package (`finance-money-bundle/serializer`,
   ADR-0008) will eventually expose.

The longer the contract stays implicit, the more production
code outside the bundle assumes a specific encoding. Locking the
contract now, while only `jsonSerialize()` is shipped, is
materially cheaper than locking it after three consumers have
written reverse-engineered decoders.

## Decision

### 1. The canonical JSON shape

```json
{
  "amount": "12.34",
  "currency": "USD"
}
```

- `amount`: a decimal string with the exact number of fractional
  digits equal to the currency's `scale()`. Trailing zeros are
  significant and preserved. The string is the canonical form
  produced by `Decimal\Decimal::canonicalString()` after the
  amount has been quantised to the currency's scale. The string
  carries no exponent, no sign prefix other than `-` for negative
  values, no thousands separator, no currency symbol.
- `currency`: an ISO 4217 alpha-3 code. Always uppercase. No
  numeric code. No symbol. No name.
- No additional keys. No metadata. No version tag. No
  timestamp. Round-trip is the only purpose; side-channel data
  goes through other entry points.

### 2. Round-trip identity

For every `Money $m` constructed through the public API:

```
$m === Money::of($m->jsonSerialize()['amount'], $m->jsonSerialize()['currency']);
```

is the property-based invariant the bundle must hold. The
inverse direction is also guaranteed:

```
Money::of($amount, $currency) === Money::of($amount, $currency);
```

is reference equality when the amount string and currency are
equal, because `Money` is a `final readonly` value object whose
identity is the (amount, currency) pair (cross-link ADR-0004).

### 3. Currency lookup contract

The decoder accepts only ISO 4217 alpha-3 codes. It does NOT
accept numeric codes, symbols, or names. Host applications that
maintain their own locale-aware aliases must resolve them to
the alpha-3 code before calling `Money::of()`. Numeric-code
decoding is a host concern; the bundle does not ship a
numeric-to-alpha lookup table (cross-link ADR-0012).

### 4. Failure mode contract

- `amount` not parseable as a decimal string: `InvalidAmountException`
  with `raw_value` in context, raised by `Money::of()`.
- `currency` not registered in the target `CurrencyRegistry`:
  `UnknownCurrencyException` with `code` in context, raised by
  `CurrencyRegistry::get()`.
- `amount` carries a fractional-digit count greater than the
  currency's `scale()`: the string is accepted, the value is
  quantised to the currency's scale using `RoundingMode::HALF_UP`
  (cross-link ADR-0013), and the quantised result is the
  reconstructed `Money`. This is the documented "lossy
  deserialisation" behaviour; consumers that want lossless
  serialisation must encode the scale explicitly (for example
  by carrying the `Currency` object alongside the amount, not
  just the code).
- `amount` carries a fractional-digit count less than the
  currency's `scale()`: trailing zeros are appended to reach
  the canonical scale; no precision loss.

### 5. Binary format forward compatibility

The bundle reserves the right to expose a binary equivalent
(`Decimal\Decimal::toBytes(): string` and the inverse factory)
in a future minor release. The shape will be:

```
bytes[0..3]    : 4-byte big-endian uint32 representing the scale
bytes[4..4+n-1]: n bytes of ASCII decimal digits (sign + digits + dot)
```

The byte length is derived from the canonical string's byte
length. No additional fields. This shape is documented here
so the sub-package can land it without renegotiating the
contract.

### 6. Test surface

- **Golden test**: a frozen JSON fixture covering 25 representative
  (amount, currency) pairs, including: positive and negative
  amounts; the boundaries of every supported scale (0, 2, 3, 4, 8);
  currencies whose `type()` is `Fundamental` (XAU, XAG); one
  Historical currency; the smallest non-zero amount; the largest
  amount that fits in `PHP_INT_MAX` minor units.
- **Property-based test** (`tests/Property/Money/SerializationTest.php`):
  for 1000 random (amount, currency) pairs, the round-trip
  identity holds within 1 minor unit (the quantisation boundary).
- **Negative round-trip test**: every exception path described
  in § 4 is hit by a dedicated unit test.
- **Forward-compatibility test**: the canonical JSON for a
  known fixture decodes identically through PHP's `json_decode`,
  `simdjson`, and any vendor-supplied fast parser in the
  integration test matrix.

### 7. Cross-format determinism

The canonical string produced by `jsonSerialize` MUST equal the
canonical string produced by any future binary serialiser and
any future Protobuf / Avro schema. This is a contract on the
`Decimal\Decimal::canonicalString()` output, not on the
serialiser implementations. Any future serialiser that emits a
different string is a contract violation.

## Alternatives

1. Embed the scale in the JSON shape. Rejected: redundant with
   the currency, which carries the scale. Adding it would force
   every consumer to maintain two parallel sources of truth.
2. Emit a numeric major+minor pair instead of a string.
   Rejected: introduces scale ambiguity at the boundary (is
   `amount_minor=12345` at scale 2 → 123.45 or scale 5 → 0.12345?).
3. Use a tagged format with an explicit `version` key.
   Rejected: every version bump is a contract break for the
   field's existence; locking the versionless shape now keeps
   the option open for a clean `v2` introduction later.
4. Make the JSON shape private and require consumers to use a
   serializer sub-package. Rejected: bans the cheap `json_encode`
   path that consumers already use in practice and that the
   existing test suite asserts on.

## Consequences

- `Money::jsonSerialize()` output becomes a contract, not an
  implementation detail. Breaking it is a SemVer-major event.
- The serializer sub-package (`finance-money-bundle/serializer`)
  can ship without renegotiating the shape: it consumes
  `jsonSerialize()` output and emits JSON, MessagePack, or
  Protobuf that all conform to the same amount/currency
  decomposition.
- A documentation generator (e.g. Sami, phpDox) can extract the
  per-section docblocks and produce a stable API reference for
  the serializer sub-package.
- The first version of the contract enters 1.x with no
  `version` field; a future 2.0 may add one explicitly.

## Follow-up

- implement the contract test matrix (developer task, immediately
  after this ADR is accepted — see `DE-NNN` proposal);
- document the contract in `docs/contracts/money.md` (architect task);
- cross-link from `docs/components/money.md` (architect task);
- land the binary serialiser bytes shape in a future minor of
  `finance-money-bundle/serializer` (developer task, sub-package scope);
- add the serialization contract to the Wave 5 acceptance
  criteria in `docs/ROADMAP.md` (architect task).

## Acceptance criteria

- `Money::jsonSerialize()` output for the 25-row golden fixture
  matches the frozen JSON byte-for-byte;
- the round-trip invariant holds for 1000 random (amount, currency)
  pairs;
- every failure mode in § 4 is asserted by a dedicated unit test;
- `docs/contracts/money.md` publishes the JSON shape, the
  round-trip invariant, and the failure mode contract in full;
- the existing `tests/Unit/Money/FormatAndSerializeTest.php`
  continues to pass without modification;
- the serializer sub-package's planned contract inherits this
  shape without modification.
