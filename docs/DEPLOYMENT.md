# Deployment status

Only a local loopback sandbox is runnable. `npm run sandbox` listens on `127.0.0.1:4173` by default. This is not a public admin service. No UAT or live environment, deployment pipeline, database backup, Redis queue, secret configuration, monitoring or rollback procedure exists. Do not publish this server as an authenticated application.

The planned UAT/live stack follows the concept: Ubuntu/Nginx, isolated MySQL databases and Redis prefixes/instances, distinct app URLs and credentials, queue workers, health checks, backup/restore rehearsal and rollback. Add those after a persistent authoritative API exists and review any deployment with the owner.
