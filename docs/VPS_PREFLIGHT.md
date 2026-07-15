# Hostinger VPS Preflight

## Current verified information

- Target application hostname: `erp.alektraepc.com`
- Expected VPS address: `200.97.170.22`
- DNS resolved to `200.97.170.22` during repository preparation.
- Public-key SSH authentication was unavailable in the audit session (`Permission denied`), so no remote command or mutation was performed.

Recheck DNS immediately before deployment because this document is not a live status source.

## Manual read-only checks

Run these commands over a trusted SSH connection as a non-root sudo-capable administrator. They do not intentionally modify the VPS:

```bash
id
hostnamectl
uname -a
cat /etc/os-release
date
timedatectl status
uptime
free -h
df -hT
df -ih
lsblk
docker version
docker info
docker compose version
docker system df
systemctl --no-pager --full status docker
ss -lntup
sudo ufw status verbose
sudo iptables -S
sudo nft list ruleset
```

If Dokploy is already installed:

```bash
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Status}}\t{{.Ports}}'
docker network ls
docker volume ls
```

Review logs without printing environment variables or inspecting secret-bearing container configuration:

```bash
journalctl -u docker --since '24 hours ago' --no-pager
dmesg --level=err,warn
```

## Acceptance criteria

- A supported 64-bit Linux distribution receives security updates.
- System time is synchronized.
- At least 4 vCPU and 8 GB RAM are available for the initial combined application/database workload.
- SSD free space and inodes cover current data, Docker layers, builds, logs, upload growth, PostgreSQL growth, and backup staging.
- Docker Engine and Compose v2 are healthy.
- Only SSH, HTTP, and HTTPS are intentionally public.
- PostgreSQL `5432`, Redis `6379`, Next.js `3000`, PHP-FPM `9000`, and gateway `8080` are not publicly exposed.
- SSH root/password login is disabled after public-key access is tested.
- The administrator account uses a unique key and limited sudo.
- Hostinger snapshots and independent encrypted off-host backups are configured.
- Dokploy/Traefik is the only process binding public ports `80` and `443`.

## Network checks from an external workstation

```bash
nslookup erp.alektraepc.com
curl -I http://erp.alektraepc.com
curl -I https://erp.alektraepc.com
```

After deployment, HTTP must redirect to HTTPS and the certificate must cover `erp.alektraepc.com`. Do not scan ports without authorization. At minimum, verify through the Hostinger firewall UI that database and internal application ports have no public rules.

## Required actions before go-live

1. Establish and test SSH public-key access.
2. Record CPU, RAM, disk, inode, and Docker versions.
3. Confirm firewall and listening-port output against the acceptance criteria.
4. Confirm off-host database and upload backup destinations.
5. Test a Dokploy-managed PostgreSQL backup and restore to an empty rehearsal database.
6. Confirm monitoring for disk exhaustion, container restarts, HTTP failure, queue backlog, and backup failure.

Do not mark the VPS preflight complete until a human with authorized access records these results.
