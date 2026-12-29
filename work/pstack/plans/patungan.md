# Patungan MVP plan

Let a guest review a receipt, share a public link, and split orders in Bahasa Indonesia. A completed split must account for every rupiah. Build P1 through P5 in order.

## How to read this

Check each box only after saving its evidence. Each phase depends on the previous one. Use the poteto-mode autopilot-stack playbook if PRs are authorized. The project owner reviews and merges each change. This plan authorizes no implementation or publishing.

## Program checklist

### Arm the program

- [ ] Wait for explicit approval. Record the decisions in Appendix C and confirm the project root. Git currently reports no repository.
- [ ] Record available tools and the installed playbooks. Track progress in the active session. Stop on hold.

### Spawn owners

- [ ] Assign one implementer per phase in sequence. Keep writes in the listed areas. Review every UI change with the owner.

### PR mechanics, for every PR

- [ ] If authorized, check the remote and available forge tooling. Base each draft on its predecessor. Run Pint, the application tests and the asset build before pushing. Review the diff and resolve findings.

### Verdict and merge, for every PR

- [ ] Check the exact revision against the evidence below. Audit monetary correctness and access separately. Repeat affected checks after changes. Leave landing to the owner.

### Boot recipe, for every live lane

- [ ] Use an isolated MySQL test database, a local Laravel server and built assets. Use synthetic receipts and mocked HTTP. Run each scenario on the base first, then the candidate. Record missing base behavior explicitly.
- [ ] Save screenshots or terminal captures under /tmp/patungan/P1 through P5. Record short videos for UI review. Use a browser with separate guest profiles for claims.
- [ ] For each performance check, alternate five warm base and candidate runs on the same device. Record median time and request counts. Investigate regressions above 20% for comparable runs. For new local flows propose 500 ms for server work and 1 second to visible feedback, excluding external latency. These are provisional engineering checks.

## Establish the ledger and access rules (P1)

**Depends on.** None.

**Files.** Laravel project root, database/migrations, app/Models, app/Services, config, tests.

**Build.**

- [ ] Initialize Laravel 13 with PHP 8.3+, Livewire 4, Alpine, Tailwind 4 and MySQL. Preserve PRD.md. Set Indonesian locale. Keep guest routes free of account dependencies.
- [ ] Create bills, bill_items, participants, item_allocations and allocation_members. Enforce foreign keys, unique participant positions per bill, unique allocation slots and unique membership. Reserve quantity once per allocation. An exclusive allocation has one slot.
- [ ] Use separate random public and host links. Hash private credentials. Scope participant edit credentials to the bill in a secure HttpOnly cookie. Reauthorize every write. Protect private pages against referrer leakage and redact tokens in logs.
- [ ] Build BillCalculator with integer rupiah. Bound input and intermediate products against overflow. Divide shared costs and equal charges by stable expected slots. Apply largest remainders to proportional amounts with stable tie breaks and an unallocated bucket. Keep empty shares outstanding. Reject negative totals, excessive discounts and proportional nonzero charges on zero subtotal.

**You see.** The PRD example gives Rp115.000, Rp71.000 and Rp49.000.

**Verify, unit.** Run php artisan test for AC-07, AC-08 and AC-13. Include a one-rupiah remainder and an empty shared slot.

**Verify, live.** Capture the example on MySQL in example.png. Capture separate guest and host authorization results in access.png.

**Verify, perf.** Time one calculation for 50 lines and 10 guests and the full local example run.

**Review gate.** None for internal logic.

**Merge.** Record passing checks and owner approval.

## Review a manual receipt (P2)

**Depends on.** P1.

**Files.** routes/web.php, app/Livewire, resources/views, resources/css, lang/id and tests/Feature.

**Build.**

- [ ] At / offer Input Manual. Keep a private session draft. Let hosts add, edit and remove lines in Periksa Struk. Require positive whole quantities and nonnegative integer amounts. Show discrepancies beside the fields. Block unresolved line and printed total differences.
- [ ] Review missing charges before treating them as zero. Apply item discounts once. Record included charges separately from additions. Default tax and percentage service to Berdasarkan Pesanan and flat service to Dibagi Rata. Ask about unknown types. Let hosts choose each method independently and set at least two participants.
- [ ] Use a single column, clear price alignment, generous touch targets and visible focus. Translate all application text, validation, empty states, errors and accessible labels.

**You see.** Buat Patungan becomes available after reconciliation.

**Verify, unit.** Run php artisan test for AC-03 and AC-13 with included tax and mismatched printed totals.

**Verify, live.** Save corrected.png after correcting a mismatch. Save mobile.png at 360 px with no overflow and readable Rp25.000 prices.

**Verify, perf.** Measure server validation and time to the corrected total.

**Review gate.** Show both screenshots and a recording of manual entry.

**Merge.** Record passing checks and owner approval.

## Add optional receipt scanning (P3)

**Depends on.** P2.

**Files.** app/Services, app/Livewire, config/services.php, .env.example, resources/views and tests/Feature.

**Build.**

- [ ] Offer Foto Struk and file selection. Explain external processing and possible free-tier data use before upload. Validate actual JPEG, PNG or WebP content and the 5 MB limit. Strip metadata where practical. Remove temporary images after processing, including error paths.
- [ ] Use Laravel HTTP Client in ReceiptExtractor with server-only credentials, configurable Flash-Lite model, timeout, per-IP and global limits and short-lived successful results keyed by image hash. Prevent duplicate scans. Keep billing disabled.
- [ ] Treat receipt text as data. Validate structured output against section 6. Preserve unknowns for review. Reject unsupported currency. Show progress and preserve existing edits on failure. Keep manual entry available without a key. Exclude images and raw responses from logs.

**You see.** Scans open the same Periksa Struk draft. Failures offer Input Manual.

**Verify, unit.** Run php artisan test with HTTP fakes for AC-01, AC-02 and AC-14. Check timeout, 429, malformed JSON, invalid files, cache hits and missing credentials.

**Verify, live.** Save scan.png for a valid fixture and fallback.png for a timeout with previous edits intact.

**Verify, perf.** Measure upload processing and time to progress feedback. Confirm zero provider calls on a cache hit.

**Review gate.** Show scan and fallback captures and recording.

**Merge.** Record passing checks and owner approval.

## Publish and split a bill (P4)

**Depends on.** P3.

**Files.** routes/web.php, app/Livewire, app/Actions, resources/views and tests/Feature.

**Build.**

- [ ] Revalidate and publish atomically. Separate the private management URL at /manage/{hostToken} from the public URL at /b/{publicToken}. Explain loss of access. Salin Link and WhatsApp share only the public URL.
- [ ] Let guests enter Nama Kamu, choose quantities and create or join shared allocations. Show available units, open slots and a sticky Estimasi Total with Konfirmasi Pesanan. Preview the full breakdown. Recalculate on the server without Gemini.
- [ ] In a MySQL transaction lock the bill first for every edit, reset or claim. Recheck authorization, receipt version, remaining quantities, participant capacity and membership. Require at least one selection. Allow duplicate names. Refresh stale availability with an Indonesian explanation.
- [ ] Lock receipt terms after the first claim. Allow host corrections and removal. Require explicit confirmation to clear claims atomically, invalidate edit rights and unlock terms.
- [ ] At /b/{publicToken}/summary show Total Kamu and Ringkasan Patungan. Include all item and charge breakdowns, allocated and remaining amounts, missing items and slots. Offer individual and group copy actions. Require exact headcount, quantities and slots for completion. Assert equality with the receipt total.

**You see.** A shared unit stays reserved once as the second guest joins.

**Verify, unit.** Run php artisan test for AC-04 through AC-06, AC-09 through AC-12, AC-14 and AC-16. Race separate MySQL connections for the final unit and final slot.

**Verify, live.** Save share.png with the public payload only, race.png with one successful last-unit claim, and complete.png with an exact final sum. Use synthetic credentials and redact secrets.

**Verify, perf.** Measure claim transaction time and time to the refreshed summary. Confirm zero AI calls.

**Review gate.** Show the three captures and record a shared claim and reset.

**Merge.** Record passing checks and owner approval.

## Verify the full guest flow and expiry (P5)

**Depends on.** P4.

**Files.** routes/console.php, app/Models, tests, resources/views, lang/id, README.md and .env.example.

**Build.**

- [ ] Enforce expiry on access. Schedule deletion of expired bills and related records. Disclose the approved retention period.
- [ ] Document setup, MySQL tests, scheduler, configuration, AI limits, temporary storage cleanup and manual fallback. Keep payments, accounts, history, reminders, dashboards and multi-currency outside scope.

**You see.** Expired links show an Indonesian message. A new bill works without AI.

**Verify, unit.** Run php artisan test, vendor/bin/pint --test and npm run build. Record AC-01 through AC-16 results and expiry checks.

**Verify, live.** Save guest.png after a manual split on a narrow phone, keyboard.png with the sticky action usable, and expired.png after expiry. Check all five pages at 320, 390 and 768 px for AC-15.

**Verify, perf.** Measure summary query count and time to visible totals for 50 lines and 10 guests. Check for queries repeated per item.

**Review gate.** Show captures and a recording of the full flow.

**Merge.** Record passing checks and owner approval.

## Close the program

- [ ] Record evidence per phase and unresolved deployment checks. Confirm all 16 acceptance criteria before release.

## Appendix A. Prototype evidence

No prototype or runtime tests were run. The workspace contains the PRD and no application. PHP 8.3.36, Composer, Node, npm and a MySQL client are present. Database connectivity and browser automation remain unverified.

## Appendix B. Alternatives rejected

Use Eloquent, Livewire and three focused responsibilities for extraction, calculation and transactional writes. A separate API, repository layer, queue worker and real-time server add no required MVP behavior.

## Appendix C. Risks

| Phase | Decision proposed for review |
|---|---|
| P1 | Keep guest access, IDR, fixed headcount and equal shared slots. Count the host only if claiming. Default bill discounts to proportional. |
| P2 | Confirm included charges manually because the AI schema has no inclusion flag. |
| P3 | Verify model eligibility, quota, data terms and extraction quality with approved samples before deployment. |
| P4 | Keep occupied shared allocations fixed. Free a departing guest's slot and release the quantity when the last member leaves. Allow edits after completion and reopen estimates on any gap. |
| P4 | Warn if selections leave no items or slots for remaining guests. Allow correction by the participant or host. |
| P5 | Expire bills 30 days after publication by default. Make this configurable. |

## Appendix D. Links and reading list

Use [PRD.md](../../../PRD.md) sections 4 through 6 for business rules and sections 7 through 12 for interface, acceptance and scope. Review architecture with the how playbook at P1. Use interrogate if a design remains contested. Keep decisions and evidence with each phase.
