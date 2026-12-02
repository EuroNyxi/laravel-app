# Sandbox Shell

Agents can execute shell commands. Every command runs inside an ephemeral,
isolated Docker container (the "sandbox"). This document describes the
boundaries, the threat model, and the known residual risks.

## How it works

1. The model is offered a `shell` tool when both the global switch
   (`SANDBOX_ENABLED`) and the agent's configuration
   (`configuration.shell = true`) are enabled.
2. `SandboxManager` builds a `docker run` command **as an argument
   vector** (never through a shell, so the model's command cannot inject
   arguments into the docker CLI itself).
3. The command executes, stdout and stderr are captured as they arrive,
   and the combined output (truncated to `SANDBOX_MAX_OUTPUT_CHARS`)
   flows back to the model as the tool result, together with the exit
   code. Timeouts are reported to the model as text so it can react.

## Isolation properties

| Property | Enforcement |
| --- | --- |
| Process isolation | Ephemeral container (`docker run --rm`), no other processes of the host are reachable |
| User | Runs as the workspace owner's uid:gid (non-root in normal deployments); combined with dropped capabilities the process cannot bypass file permissions |
| Network | `--network none` by default; no network access at all (can be opened globally via `SANDBOX_NETWORK`) |
| Memory | `--memory` (default 256m) |
| CPU | `--cpus` (default 0.5) |
| Processes | `--pids-limit` (default 64) |
| Time | `SANDBOX_TIMEOUT_SECONDS` (default 60); on timeout the container is force-killed by name |
| Capabilities | `--cap-drop ALL`, `--security-opt no-new-privileges` |
| Root filesystem | `--read-only` with a small `/tmp` tmpfs (`noexec,nosuid`) |
| Filesystem | Only the agent's own workspace is mounted, read-write, at `/workspace` |
| Timezones | The host timezone database is mounted read-only at `/usr/share/zoneinfo` (`SANDBOX_MOUNT_ZONEINFO`) so `TZ=…` works without tzdata in the image |
| Docker socket | Never mounted into the sandbox |
| Output size | Truncated before being fed back into the chat |

## Filesystem isolation

Each agent configuration gets its own persistent workspace:

```
{workspace_base_path}/agent-{agent_configuration_id}
```

The base path defaults to `storage/app/sandboxes`. When the app itself
runs inside a container, `SANDBOX_WORKSPACE_BASE_PATH` must point to the
directory as seen by the Docker daemon on the host (not the in-container
path), otherwise the volume mount targets the wrong directory.

Agents can never see each other's workspaces: only the calling agent's
own directory is mounted.

## Threat model

**What is protected against:**

- A malicious or broken command modifying app files, configuration, or
  anything outside its own workspace (read-only rootfs, single rw mount).
- Resource exhaustion of the host (memory, CPU, PID and time limits).
- Data exfiltration over the network (no network by default).
- Command output flooding the chat or the provider context (truncation).
- Tool-injection into the docker CLI (argument vector, no shell on the
  host side).
- Privilege escalation inside the container (`cap-drop ALL`,
  `no-new-privileges`, non-root user).
- Cross-agent data access (per-agent workspace mounts; the sandboxed
  process runs as the workspace owner and cannot read other agents' directories unless they are world-readable by that uid).

**Residual risks (accepted for now, documented for later hardening):**

- Container escape via kernel vulnerabilities. Containers are not a
  security boundary against a determined attacker with kernel exploits;
  user namespaces / rootless Docker / gVisor-style runtimes would raise
  the bar and are candidates for later.
- When the app itself runs as root (e.g. in a plain dev container), the
  workspace owner is also root, so the sandbox process runs as root
  (still without capabilities and with the read-only rootfs).
- Workspaces persist on the host between commands; a command can read
  and write all files of its own agent's workspace by design.
- API keys and other secrets of the app are not present in the sandbox,
  but anything the chat itself put into the workspace is readable by the
  next command.
- Network policy is all-or-nothing per deployment; per-skill /
  per-server allowlists from the skill manifest (`permissions.network`)
  are enforced once skills execute in the sandbox.

## Skill integration

Skill manifests (#45) declare `permissions.shell`
(`none|restricted|full`). The enforcement of these per-skill levels on
top of this sandbox primitive happens with the skill execution work; the
sandbox described here is the execution engine underneath.
