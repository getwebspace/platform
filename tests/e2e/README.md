# Admin panel UI tests (Playwright)

Browser tests of `/cup` against the running dev container (`make up`, http://localhost:9000).
They make their own panel user (`e2e` / `e2e-pass-12345`, see `support/create-admin.php`) and clean up the data they create.
The dev database is SQLite with one writer, so the tests run in one worker.

```bash
make run-e2e                 # install (first time) and run everything
cd tests/e2e && npx playwright test --project=mobile    # only the phone viewport (@mobile)
cd tests/e2e && npx playwright test --ui                # interactive
cd tests/e2e && npx playwright show-report report       # the last HTML report
```

`BASE_URL` points at another host; `E2E_NO_DOCKER=1` skips creating the user (it must exist).
