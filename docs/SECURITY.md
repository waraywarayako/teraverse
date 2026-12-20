# Security status

Current sandbox: loopback binding, JSON-only POST, body size limit, strict simulation option/config validation, no external network call, no secrets, no persistent account data, no payment or payout endpoints. Economic mutations exist only in memory for a requested run. The TG ledger rejects unbalanced postings, negative ordinary balances, duplicate keys, self-transfer and issuance beyond the cap. The simulated cash treasury rejects unfunded commitments. These are tested guards, not a production security review.

Before an internet-facing server: implement authenticated sessions, CSRF protection where cookies apply, role-based access, maker-checker for funding/config, replay protection, transaction isolation, password and secret management, rate limits, abuse/collusion checks, audit retention, encryption, backup/restore, and dependency review. Keep local/UAT/live credentials and databases separate. Never use real player or financial data in the digital twin.
