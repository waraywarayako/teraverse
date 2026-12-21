# Deployment status

Two local services are runnable: the Node sandbox on `127.0.0.1:4173` and the Laravel API on `127.0.0.1:8000`. Neither is a public production service. The Node dashboard has no authentication. The Laravel app has local SQLite, an isolated MySQL test database, account authentication, capped starter TG, a read-only wallet statement, a finite NPC wheat purchase route and an internal player market service. It has no player order or real finance endpoints. No UAT or live environment, deployment pipeline, database backup, Redis queue, secret configuration, monitoring or rollback procedure exists. Do not publish either local service as a production game.

The planned UAT/live stack follows the concept: Ubuntu/Nginx, isolated MySQL databases and Redis prefixes/instances, distinct app URLs and credentials, queue workers, health checks, backup/restore rehearsal and rollback. Add those after a persistent authoritative API exists and review any deployment with the owner.
