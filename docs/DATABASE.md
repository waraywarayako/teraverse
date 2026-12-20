# Database proposal

No database migration has run. This is the schema plan for the authoritative server, to be revised before the first migration.

| Module | Main tables and keys | Critical invariant |
| --- | --- | --- |
| Identity | `users(id)`, `roles(id)`, `user_roles(user_id,role_id)`, `sessions(id)` | Role checks on server; session rotation and rate limits |
| World | `territories(id,seed)`, `chunks(id,territory_id,x,y)`, `plots(id,chunk_id,x,y,state)`, `leases(id,plot_id,user_id,start_at,end_at)` | Unique plot coordinates; no overlapping active ownership/lease |
| Businesses | `businesses(id,owner_id,plot_id,industry_id,status)`, `industries(id)`, `equipment(id,business_id)`, `workers(id,business_id,state)`, `tasks(id,worker_id,completion_key,due_at,state)` | Unique completion key; bounded catch-up; no overlapping worker task |
| Production | `products(id)`, `recipes(id,version)`, `recipe_inputs(recipe_id,product_id,quantity)`, `inventory(business_id,product_id,quantity,reserved,capacity)`, `production_jobs(id,business_id,recipe_id,state)` | Atomic reservation and completion; nonnegative and capacity-bound stock |
| Market | `orders(id,owner_id,side,product_id,price_tg,remaining,status)`, `fills(id,buy_order_id,sell_order_id,quantity,price_tg)`, `deliveries(id,fill_id,state)` | No self-trades; price and budget checks; fill once |
| TG ledger | `tg_accounts(id,owner_type,owner_id,origin,balance)`, `tg_transactions(id,idempotency_key,reason,created_at)`, `tg_postings(id,transaction_id,account_id,delta)` | Unique idempotency key, sum of postings zero, nonnegative non-issuer accounts, immutable history |
| Obligations | `obligations(id,business_id,type,amount_tg,due_at,state)`, `tax_periods(id,business_id,profit_tg,rule_version)`, `reservations(id,account_id,amount_tg,purpose,state)` | No double-count of already reserved/paid costs |
| System | `soe(id,industry_id,budget_account_id,state)`, `soe_cycles(id,rule_version,forecast_json)`, `npc_orders(id,budget_account_id)` | Per-industry/global caps and finite budget |
| Simulated treasury | `cash_events(id,type,centavos,status)`, `reward_quotes(id,rule_version,expires_at)`, `reward_commitments(id,idempotency_key,centavos,state)` | Separate currency ledger; no unfunded commitment; no live provider data in local/UAT |
| Control | `config_versions(id,version,effective_at,body,status)`, `audit_events(id,actor_id,action,created_at)`, `notifications(id,user_id)` | Approved config versions only; append-only audit |

Use integer TG and centavos, indexed foreign keys, unique idempotency keys, transactional row locks or equivalent serializable operations. The issuer account is the sole negative-balance exception. Origin is tracked through TG accounts; transfers must preserve restrictions, and eligibility must not be inferred from a wallet's total balance. Add backup/restore rehearsal before UAT. Actual table DDL and migration ordering remain to be implemented.
