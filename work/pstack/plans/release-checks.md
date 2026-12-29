# Patungan release checks

The application tests use synthetic receipts and isolated databases. The browser and deployment checks below still need results before release.

| PRD | Scenario | Evidence |
| --- | --- | --- |
| AC-01 | Editable receipt scan | ScanReceiptTest passed with mocked Gemini responses. Real receipt quality remains unverified. |
| AC-02 | Scan fallback | ScanReceiptTest passed for HTTP 429, timeouts, invalid JSON, missing credentials and draft preservation. |
| AC-03 | Reconciliation | ReceiptReviewTest and ScanReceiptTest blocked mismatched totals until corrected. |
| AC-04 | Separate links | PatunganTest checked the WhatsApp message and public HTML. ReleaseTest checked private data and response headers. |
| AC-05 | Guest claims | PatunganTest passed. Separate cookie jars also completed the guest flow through Laravel HTTP requests. |
| AC-06 | Last unit or shared slot | ConcurrentClaimTest passed with separate PHP processes on SQLite. MySQL verification remains open. |
| AC-07 | Flat service fees | BillCalculatorTest reproduced the Rp235.000 example. |
| AC-08 | Proportional fees | BillCalculatorTest checked large products and stable remainders. |
| AC-09 | Shared items | PatunganTest checked slot capacity, joining and release of reserved units. |
| AC-10 | Edit rights | BillAccessTest and PatunganTest checked duplicate names, host corrections, guest cookies and revocation. |
| AC-11 | Partial summary | PatunganTest covered remaining items, slots and pending discounts. |
| AC-12 | Complete summary | ReleaseTest verified Rp500.050 for 50 lines and 10 guests in five database queries. |
| AC-13 | Rounding and exceptions | BillCalculatorTest and ReceiptReviewTest covered included tax, zero subtotal, excessive discounts and negative guest totals. |
| AC-14 | Invalid requests | ScanReceiptTest and ReleaseTest covered invalid uploads, escaped user text, CSRF and access across bills. |
| AC-15 | Mobile layouts | Playwright discovered three test cases. The sandbox blocked the PHP listener and Chromium startup. No visual pass was recorded. |
| AC-16 | Reset | PatunganTest checked explicit confirmation, removal of claims and revoked edit rights. |

RetentionTest checked expiry at the exact cutoff, denied writes, dry-run behavior, cascading deletion, active bill preservation and a second cleanup run.

A local SQLite measurement used five warm Laravel HTTP requests with cached configuration, routes and views. The median time to return HTML containing the 50-item total was 6.4 ms. Network time and browser rendering were outside this measurement.

## Before deployment

- [ ] Run the [MySQL suite](../../../README.md#verification) against an empty test database and confirm both races have one winner. Keep the application database separate.
- [ ] Run the mobile suite. Review the home, receipt, management, claim, summary and expired views at 320, 390 and 768 px. Check touch controls and the sticky action with a phone keyboard open.
- [ ] If scanning is enabled, verify free-tier access and quota in AI Studio. Test approved redacted receipts, upload limits, camera orientation and manual fallback on the target device.
- [ ] Verify HTTPS, private link handling, secure cookies and access log redaction on the deployed server.
- [ ] Confirm the scheduler runs every minute and observe an hourly cleanup on staging.
