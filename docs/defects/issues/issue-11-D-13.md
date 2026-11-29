**Defect:** D-13 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** WF1 · **Tests:** REC-02b (`test_recovery.py`) · **Risk:** R06 · **Pareto category:** API contract

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `docker pause sqe_dolibarr_db`
2. `POST /stockmovements {… "qty":5}` with a 5 s client timeout → timeout
3. `docker unpause sqe_dolibarr_db`
4. Send the same request again (blind retry)

**Expected:** One movement (+5).
**Actual:** Two movements (+10): the first write committed after the client gave up.
**Evidence:** pytest XFAIL REC-02b; REC-02 (read back before retry) passes.

### Root cause (5 Whys)
1. A retry duplicates the movement.
2. The first request's transaction completes after the DB resumes.
3. The API has no idempotency key, so it cannot detect a repeated request.

**Fishbone category:** Requirement (no idempotency) · Code
**Corrective action:** Accept an idempotency key (e.g. `movementcode`) and reject duplicates.
**Preventive action:** Document: clients must read back before retrying (REC-02).

**Triage decision:** Won't fix upstream — documented

Full write-up: `docs/defects/defect-log.md` (D-13).
