# Deploying EuroNyxi on a Hetzner Cloud Server

This guide takes you from a brand-new Hetzner Cloud server to a running
EuroNyxi installation with HTTPS. The installation script
(`install.sh` in the repository root) does all the work; this document
explains the environment it expects, what it does, and how to operate the
server afterwards.

## 1. Create the server

In the Hetzner Cloud Console:

- **Type:** the smallest tier with 4 GB RAM (CX22 / CAX11) is enough for a
  single-user instance.
- **Image:** Debian (12 or 13).
- **Location:** any EU location.
- **SSH key:** add your public key and use it to log in. Do not rely on
  root password authentication.

## 2. DNS

Point an A record at the server's IPv4 address, e.g.:

```
bot.example.com.    IN    A    <your-server-ip>
```

Wait until `ping bot.example.com` resolves to the server before
continuing - the TLS certificate step below requires it.

## 3. First login and base setup

```bash
ssh root@<your-server-ip>
apt update && apt full-upgrade -y
```

Security updates should already be applied (the installer assumes a
system that is up to date). We recommend enabling
`unattended-upgrades` so the server stays that way:

```bash
apt install -y unattended-upgrades
```

## 4. Install EuroNyxi

```bash
wget -O install.sh https://raw.githubusercontent.com/EuroNyxi/laravel-app/main/install.sh
bash install.sh --domain bot.example.com --email you@example.com
```

- `--domain` (required): the DNS name from step 2. A Let's Encrypt
  certificate is requested and auto-renewal is enabled.
- `--email` (optional but recommended): the address Let's Encrypt
  uses for expiry notifications. Without it the certificate is registered
  without an email address.

The script is idempotent and safe to re-run: **re-running it updates the
installation** (code, dependencies, migrations, frontend build, caches)
without touching your `.env`, the database or installed skills.

### What the script does

1. Detects the Debian release and picks PHP accordingly (Debian 13 ships
   PHP 8.4; on Debian 12 it adds the sury.org repository for PHP 8.3 and
   nodesource for Node 20).
2. Installs nginx, PHP-FPM with the required extensions, Node.js, Docker,
   sqlite, certbot and ufw.
3. Clones (or updates) the application into `}/var/www/euronyxi`.
4. Creates a production `.env` (only if none exists), generates the app
   key, sets up the Docker sandbox (adds www-data to the docker group,
   pre-pulls the sandbox image and sets `SANDBOX_ENABLED=true`), runs the
   migrations and builds the frontend assets.
5. Writes the nginx vhost - including `fastcgi_buffering off`, which
   the Livewire chat streaming needs - and enables the site.
6. Opens ports 22, 80 and 443 in ufw and enables the firewall.
7. Requests the TLS certificate and restarts PHP-FPM (a restart, not a
   reload, so the docker group membership of www-data is picked up).

## 5. First login

Open `https://bot.example.com`:

1. **Register** the first account.
2. **Onboarding** runs automatically: choose your inference provider
   (Hetzner Inference, Mistral AI or any OpenAI-compatible endpoint), enter
   the base URL and API key, pick the model (loaded live from the provider,
   with a fallback list if the endpoint is unreachable) and name your
   agent.
3. Done - the chat, skills page and profile are ready.

## 6. Day-to-day operations

| Task | How |
| --- | --- |
| Update the app | `bash install.sh --domain bot.example.com` |
| Read the application log | `tail -f /var/www/euronyxi/storage/logs/laravel.log` |
| Restart PHP after config changes | `systemctl reload php8.4-fpm` |
| TLS certificate status | `certbot renew --dry-run` |

The application data lives in:

- `database/database.sqlite` - all application data,
- `.env` - the configuration including the app key,
- `skills/` - installed skills,
- `storage/` - uploads, sessions, caches, logs.

Back them up together and a restore is complete (an automated backup
solution is on the roadmap, see the backup issue).

## 7. Troubleshooting

**The installer fails at the certificate step.**
The DNS record probably does not point at the server yet (or port 80 is
blocked upstream). Check with `ping bot.example.com` and
`curl -I http://bot.example.com}, then re-run the script.

**The site answers with HTTP 500.**
Read the log: `tail -20 /var/www/euronyxi/storage/logs/laravel.log`.
Most common cause: missing write permissions - re-run the installer, it
fixes ownership for `storage/`, `database/` and
`skills/`.

**The marketplace tab shows an error.**
The GitHub API is rate limited per IP (60 requests/hour, unauthenticated).
The catalogue is cached for 10 minutes; wait and retry.

**Chat answers do not stream.**
The vhost needs `fastcgi_buffering off` - the installer sets it;
if you maintain your own vhost, make sure it stays that way.

**An update fails halfway.**
Re-run the installer; every step is idempotent. If `php artisan optimize`
complains, run `php artisan config:clear` once and re-run.

## 8. Security notes

- The installer configures ufw (22/80/443) and services are enabled on
  boot.
- Consider disabling SSH password authentication
  (`PasswordAuthentication no` in `/etc/ssh/sshd_config`)
  if you use key-based login only - the installer leaves this decision to
  you.
- `fail2ban` is a sensible addition for SSH and nginx.
- The sandboxed shell requires the web server user (www-data) to be in the
  `docker` group. Group membership is roughly root-equivalent for the
  www-data process; this is an accepted trade-off of the sandbox design
  (the sandbox itself never gets the docker socket - see
  `docs/sandbox.md` for the threat model).

## 9. Alternatives

A Docker-based deployment (container image, `docker compose` setup)
is on the roadmap; until then the bare-metal installer above is the
supported path.
