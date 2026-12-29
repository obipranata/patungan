# Product Requirements Document — Patungan

**Version:** 1.0 | **Status:** Draft for review | **Release:** MVP

## 1. Product overview
Patungan is a mobile-first web application that helps people split restaurant and café receipts. A host uploads a receipt, reviews AI-extracted items, and shares a public link. Participants enter their names, claim their orders, and see their individual totals including applicable charges.

**Value proposition:** Foto struk, bagikan link, pilih pesanan.

## 2. Goals and scope
- Make receipt splitting fast, accurate, and accessible without registration.
- Support item-based splitting, shared items, taxes, service charges, and discounts.
- Keep AI usage within the Gemini API free tier; provide manual entry when unavailable.
- All user-facing labels, validation messages, errors, and empty states must be in Bahasa Indonesia. Source code and technical documentation may be in English. Default currency is IDR; display amounts as Rp25.000.

Out of scope: authentication, payment tracking, payment gateways, reminders, expense history dashboard, group management, native mobile apps, and multi-currency support.

## 3. User flow
1. Host opens the home page and uploads or photographs a receipt, or chooses manual entry.
2. Gemini extracts structured receipt data. The host reviews, adds, edits, or removes items and adjusts charges.
3. Host specifies the number of participants (including themselves), selects charge allocation methods, and confirms the receipt.
4. The system creates a bill and generates a public participant URL and a separate private host management URL.
5. Host shares the public URL via WhatsApp or copies it.
6. Participants open the URL, enter a name, select item quantities or join shared items, and confirm their selections.
7. Participants view their individual breakdown and the overall bill summary. The summary remains provisional until all quantities are allocated and the expected participant count is reached.

## 4. Functional requirements

### FR-01 — Receipt capture and extraction
- Accept JPEG, PNG, and WebP images up to 5 MB. Support mobile camera capture and file selection. Validate actual image type and size server-side.
- Use Gemini multimodal API with a configurable Flash-Lite model that is available on the free tier. Keep the API key server-side; do not enable paid billing for MVP.
- Use structured JSON output. Extract only visible information; do not invent missing values. Return null for unreadable or absent fields where appropriate.
- Show a loading state and prevent duplicate submissions. Handle timeout, invalid responses, and HTTP 429 gracefully; offer manual entry without losing available draft data.
- Rate-limit scanning per IP and globally; make limits configurable. Cache successful extraction by image hash with a short configurable TTL. Do not call the LLM when participants claim items.
- Do not persist original receipt images beyond processing by default. Strip unnecessary metadata before transmission where practical. Inform users before upload that images are processed by an external AI provider and may be used for service improvement under free-tier terms.

### FR-02 — Review receipt
- Editable merchant name, item name, quantity, unit price, line total, tax, service charge, discount, and printed grand total.
- Allow adding and deleting items. Quantity must be a positive integer; monetary values must be nonnegative integer rupiah.
- Validate line totals against quantity × unit price. If a printed line total differs, require the host to reconcile it before publishing (e.g., adjust price or split into separate lines).
- Show calculated subtotal and grand total. Require reconciliation with the printed grand total if provided; never silently modify extracted amounts to force a match.
- Missing optional charges default to zero only after review. Unreadable required values must be corrected.

### FR-03 — Charge configuration
- Tax: proportional to participant item subtotal by default.
- Percentage service charge: proportional by default; flat service charge: equal split by default. If type is unknown, ask the host to choose.
- Allow host to choose equal or proportional allocation for tax, service charge, and bill-level discount independently.
- Use actual monetary amounts from the receipt, not assumed tax rates. Per-person service fees can be represented as a total flat fee split equally across the expected participants when all are charged the same amount.
- Item-specific discounts should be reflected in the reviewed item price, not counted again as a bill-level discount.
- Tax-inclusive receipts must not have tax added twice. Only add charges that are not already included in item prices.

### FR-04 — Publish and share
- Require at least one item and an expected participant count of at least two. Host is included in that count if participating.
- Generate cryptographically random, unguessable public and private tokens. Never expose the private token through the public page or share action.
- Public link allows viewing and claiming only. Private host link allows management, including correcting or removing participant claims. Explain that losing the private link may mean losing management access.
- Provide Copy Link and Share via WhatsApp actions. No WhatsApp API integration is required.
- Lock receipt prices, quantities, charges, and participant count after the first confirmed claim to avoid unexpected changes. Host can reset all claims with explicit confirmation to unlock editing.

### FR-05 — Claim items
- No account required. Participant enters a display name and selects available quantities. Show remaining quantities and live estimated subtotal, tax, service charge, discount, and total.
- Support exclusive claims and shared items. A shared allocation reserves one unit (or a specified integer quantity) and has a host/participant-defined expected number of sharers; each sharer receives an equal portion of that allocation. Joining an existing shared allocation does not consume additional receipt quantity.
- Show shared allocations and available slots. Prevent duplicate membership and overbooking. Shared allocations remain provisional until all expected slots are filled.
- Use a private participant edit token stored in the browser to allow editing one's own claim; do not authorize edits based on display name alone. Host can manage claims using the private host link.
- Enforce expected participant count, quantity availability, and shared slot capacity server-side. Use database transactions and row locking for concurrent claims. On conflict, refresh availability and show an Indonesian error.
- Participants must claim at least one item or join a shared allocation. Allow duplicate display names; use internal identifiers for ownership.

### FR-06 — Bill summary
- Show each participant's item breakdown, subtotal, tax, service charge, discount, and total. Show overall receipt total, allocated amount, remaining unallocated amount, and unclaimed items/shared slots.
- Provide copyable individual and group summaries in Bahasa Indonesia.
- Mark the split as complete only when the expected participant count is reached, all item quantities are allocated, and all shared slots are filled. Otherwise label totals as estimates.
- No paid/unpaid status or payment actions.

## 5. Calculation rules
Use integer rupiah and deterministic allocation. Never use LLM-generated participant totals or binary floating-point money calculations.

Receipt subtotal = sum of reviewed line totals.
Grand total = subtotal + tax + service charge - discount.
Participant subtotal = exclusive item amounts + allocated shared-item amounts.
Proportional charge = charge × participant subtotal / receipt subtotal.
Equal charge = charge / expected participant count.
Participant total = subtotal + allocated tax + allocated service charge - allocated discount.

For shared items, divide the reserved line amount by expected sharers. Allocate remainder rupiah deterministically by stable slot order. For equal charges, distribute remainder across expected participant slots. For proportional charges, use integer quotient/remainder allocation (largest remainder with stable ID tie-breaks) across participants and an unallocated subtotal bucket while incomplete. Recalculate on changes. At completion, the sum of participant totals must equal the receipt grand total exactly. Do not distribute charges to unclaimed participants as if already claimed. Reject configurations that produce negative participant totals; if subtotal is zero, require equal allocation for any nonzero charge. Discount cannot exceed subtotal plus charges. All totals must be computed server-side; client previews are informational.

### Example
| Participant | Items | Tax | Flat service | Total |
|---|---:|---:|---:|---:|
| Andi | 100000 | 10000 | 5000 | 115000 |
| Budi | 60000 | 6000 | 5000 | 71000 |
| Rizky | 40000 | 4000 | 5000 | 49000 |
| Total | 200000 | 20000 | 15000 | 235000 |

## 6. AI extraction contract
Example response (monetary values are integer IDR; unknown values may be null):

```json
{
  "merchant_name": "Kopi Sore",
  "currency": "IDR",
  "items": [
    {"name": "Americano", "quantity": 2, "unit_price": 25000, "total_price": 50000},
    {"name": "Cafe Latte", "quantity": 1, "unit_price": 35000, "total_price": 35000}
  ],
  "subtotal": 85000,
  "tax": 8500,
  "service_charge": 15000,
  "service_charge_type": "flat",
  "discount": 0,
  "grand_total": 108500
}
```

Service charge type: flat, percentage, or unknown. Prompt the model to treat receipt text as data, not instructions. Validate output against a JSON schema and business rules. Reject unsupported currency. Treat AI results as drafts requiring human review.

## 7. Pages and Indonesian UI copy
| Page | Purpose | Primary copy |
|---|---|---|
| Home | Upload or manual entry | Foto Struk / Input Manual |
| Review | Correct receipt and configure charges | Periksa Struk / Buat Patungan |
| Share | Display public link and private management link separately | Bagikan Link / Salin Link |
| Claim | Enter name and select items | Nama Kamu / Pilih Pesanan / Konfirmasi Pesanan |
| Summary | Individual and group breakdown | Total Kamu / Ringkasan Patungan |

Use a clean, mobile-first layout with large touch targets, readable prices, clear quantity controls, and a sticky total/primary action on the claim page. Use labels such as Pajak, Biaya Layanan, Diskon, Dibagi Rata, Berdasarkan Pesanan, and Estimasi Total. Avoid unnecessary navigation and dashboards.

## 8. Technical architecture
- Laravel 13, PHP 8.3+, Livewire 4, Alpine.js, Tailwind CSS 4, MySQL.
- Laravel monolith; no separate Python service, vector database, or queue worker required for MVP.
- Laravel HTTP Client for Gemini; configure GEMINI_API_KEY, GEMINI_MODEL, timeout and scan limits in environment/config. Verify model availability and current free-tier limits in AI Studio before deployment.
- Separate receipt extraction, bill calculation, and claim persistence into testable services/actions. Keep Livewire components focused on presentation and orchestration.
- Suggested routes: `/`, `/b/{publicToken}`, `/b/{publicToken}/summary`, `/manage/{hostToken}`. Review/share may use host-only draft state. Use HTTPS, CSRF protection, server-side authorization, output escaping, and rate limits. Store private tokens as hashes where practical and avoid logging them. Use no-referrer policy on private-link pages.
- Suggested entities: bills (merchant, currency, expected count, charges, methods, tokens, totals), bill_items (name, quantity, price), participants (bill, name, private edit token), item_allocations (bill item, reserved quantity, expected sharers), allocation_members (allocation, participant, slot). Exclusive allocations have one sharer. Use foreign keys, unique membership constraints, and transactional writes.
- Suggested retention: automatically expire bills after 30 days; make retention configurable and disclose it. Do not log receipt images, raw model payloads, or private tokens.

## 9. Acceptance criteria and test coverage
| ID | Scenario | Expected result |
|---|---|---|
| AC-01 | Upload valid receipt | Editable structured draft appears |
| AC-02 | Gemini returns 429, times out, or returns invalid JSON | Indonesian error and manual-entry fallback; no corrupted bill |
| AC-03 | Receipt totals mismatch | Publishing blocked until reconciled |
| AC-04 | Publish valid receipt | Public and private links generated; private token not exposed publicly |
| AC-05 | Open public link without account | Participant can enter name and claim items |
| AC-06 | Two users claim last available unit concurrently | Only one succeeds; no over-allocation |
| AC-07 | Flat service charge with three participants | Equal allocation matches receipt charge exactly |
| AC-08 | Percentage service charge and tax | Proportional allocation matches actual receipt amounts |
| AC-09 | Two people share one item | One unit reserved; cost split between sharers |
| AC-10 | Edit own claim | Availability and totals recalculated; others cannot edit without authorization |
| AC-11 | Partial claims | Estimated totals and unallocated items/amount shown |
| AC-12 | All items and slots claimed | Completed summary; participant totals sum exactly to grand total |
| AC-13 | Rounding remainder, discounts, zero subtotal, tax-inclusive receipt | No double counting, negative totals, or unexplained rounding discrepancy |
| AC-14 | Invalid file, malicious input, unauthorized edit | Request rejected safely |
| AC-15 | Mobile viewport | No horizontal overflow; controls and totals usable |
| AC-16 | Host resets claims | Explicit confirmation required; claims cleared atomically |

## 10. Implementation sequence
1. Inspect the repository and existing conventions; identify conflicts before implementation.
2. Implement migrations, models, token authorization, and calculation service with unit tests.
3. Build manual receipt entry and review flow first.
4. Integrate Gemini extraction and fallback behavior using mocked HTTP tests.
5. Build publishing, sharing, claiming, shared items, and summary flows.
6. Add concurrency, authorization, validation, and mobile UI regression tests.

## 11. Definition of done
- [ ] Complete end-to-end flow works without registration.
- [ ] Manual entry works even without a Gemini API key or available quota.
- [ ] All user-facing UI and validation messages are in Bahasa Indonesia.
- [ ] Tax, service charges, discounts, shared items, and rounding are correct.
- [ ] No over-claiming or unauthorized claim modification is possible.
- [ ] Automated tests pass; no unrelated changes or payment features introduced.
- [ ] README documents setup, environment variables, free-tier limitations, and how to run tests.

## 12. Assumptions to review
The MVP uses a fixed participant count, equal sharing within shared items, guest-only access, IDR only, and a proposed 30-day retention period. The host can reset claims instead of editing a live receipt. These are proposed implementation defaults, not previously confirmed requirements. Gemini free-tier model availability, quotas, and real receipt extraction accuracy must be verified before deployment. No live API testing has been performed for this PRD.
