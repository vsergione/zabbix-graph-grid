#!/usr/bin/env bash
# Seed Zabbix with demo hosts, trapper items, tags, a restricted user, and dashboards.
set -euo pipefail

API_URL="${ZBX_API_URL:-http://127.0.0.1:8080/api_jsonrpc.php}"
ADMIN_USER="${ZBX_ADMIN_USER:-Admin}"
ADMIN_PASS="${ZBX_ADMIN_PASS:-zabbix}"
SENDER_SERVER="${ZBX_SENDER_SERVER:-127.0.0.1}"
SENDER_PORT="${ZBX_SENDER_PORT:-10051}"

echo "Waiting for Zabbix API at ${API_URL} ..."
for i in $(seq 1 90); do
	if curl -fsS -o /tmp/zbx-api-ping.json -H 'Content-Type: application/json-rpc' \
		-d '{"jsonrpc":"2.0","method":"apiinfo.version","params":[],"id":1}' \
		"${API_URL}" >/dev/null 2>&1; then
		break
	fi
	sleep 2
	if [[ "$i" -eq 90 ]]; then
		echo "Zabbix API did not become ready in time." >&2
		exit 1
	fi
done

python3 - <<'PY'
import json, os, random, subprocess, sys, time, urllib.request

API_URL = os.environ.get("ZBX_API_URL", "http://127.0.0.1:8080/api_jsonrpc.php")
ADMIN_USER = os.environ.get("ZBX_ADMIN_USER", "Admin")
ADMIN_PASS = os.environ.get("ZBX_ADMIN_PASS", "zabbix")
SENDER_SERVER = os.environ.get("ZBX_SENDER_SERVER", "127.0.0.1")
SENDER_PORT = os.environ.get("ZBX_SENDER_PORT", "10051")

req_id = 1
auth = None

def rpc(method, params=None, authed=True):
    global req_id, auth
    payload = {
        "jsonrpc": "2.0",
        "method": method,
        "params": params if params is not None else [],
        "id": req_id,
    }
    req_id += 1
    if authed and auth:
        payload["auth"] = auth
    data = json.dumps(payload).encode()
    request = urllib.request.Request(
        API_URL,
        data=data,
        headers={"Content-Type": "application/json-rpc"},
    )
    with urllib.request.urlopen(request, timeout=60) as resp:
        body = json.load(resp)
    if "error" in body:
        raise RuntimeError(f"{method}: {body['error']}")
    return body["result"]

print("API version:", rpc("apiinfo.version", [], authed=False))
auth = rpc("user.login", {"username": ADMIN_USER, "password": ADMIN_PASS}, authed=False)
print("Logged in as", ADMIN_USER)

# Host group
groups = rpc("hostgroup.get", {"filter": {"name": ["Graph Grid Demo"]}, "output": ["groupid"]})
if groups:
    groupid = groups[0]["groupid"]
else:
    groupid = rpc("hostgroup.create", {"name": "Graph Grid Demo"})["groupids"][0]
print("Host group:", groupid)

# Restricted user group + user for permission testing
ugroups = rpc("usergroup.get", {"filter": {"name": ["Graph Grid Readers"]}, "output": ["usrgrpid"]})
if ugroups:
    usrgrpid = ugroups[0]["usrgrpid"]
else:
    usrgrpid = rpc("usergroup.create", {
        "name": "Graph Grid Readers",
        "hostgroup_rights": [{"id": groupid, "permission": 2}],
    })["usrgrpids"][0]

users = rpc("user.get", {"filter": {"username": ["ggviewer"]}, "output": ["userid"]})
if not users:
    rpc("user.create", {
        "username": "ggviewer",
        "passwd": "GraphGrid.1",
        "roleid": "1",
        "usrgrps": [{"usrgrpid": usrgrpid}],
    })
    print("Created user ggviewer / GraphGrid.1 (User role)")
else:
    print("User ggviewer already exists")

hosts_spec = [
    ("gg-web-01", [("env", "prod"), ("tier", "web")]),
    ("gg-web-02", [("env", "prod"), ("tier", "web")]),
    ("gg-app-01", [("env", "prod"), ("tier", "app")]),
    ("gg-app-02", [("env", "staging"), ("tier", "app")]),
    ("gg-db-01", [("env", "prod"), ("tier", "db")]),
    ("gg-db-02", [("env", "prod"), ("tier", "db")]),
]

created_hosts = []
for host, tags in hosts_spec:
    existing = rpc("host.get", {"filter": {"host": [host]}, "output": ["hostid"]})
    if existing:
        hostid = existing[0]["hostid"]
        rpc("host.update", {
            "hostid": hostid,
            "status": 0,
            "groups": [{"groupid": groupid}],
            "tags": [{"tag": t, "value": v} for t, v in tags],
        })
    else:
        hostid = rpc("host.create", {
            "host": host,
            "name": host,
            "groups": [{"groupid": groupid}],
            "tags": [{"tag": t, "value": v} for t, v in tags],
            "interfaces": [{
                "type": 1,
                "main": 1,
                "useip": 1,
                "ip": "127.0.0.1",
                "dns": "",
                "port": "10050",
            }],
        })["hostids"][0]
    created_hosts.append((host, hostid))

    items = rpc("item.get", {
        "hostids": hostid,
        "filter": {"key_": ["system.cpu.load[all,avg1]", "vm.memory.util", "vfs.fs.size[/,pused]"]},
        "output": ["itemid", "key_"],
    })
    have = {i["key_"] for i in items}
    wanted = [
        ("CPU load", "system.cpu.load[all,avg1]", "", 0, 100),
        ("Memory util", "vm.memory.util", "%", 0, 100),
        ("Disk used", "vfs.fs.size[/,pused]", "%", 0, 100),
    ]
    for name, key, units, vmin, vmax in wanted:
        if key in have:
            continue
        rpc("item.create", {
            "name": name,
            "key_": key,
            "hostid": hostid,
            "type": 2,  # Zabbix trapper
            "value_type": 0,  # float
            "units": units,
            "delay": "0",
            "history": "7d",
            "trends": "90d",
            "tags": [{"tag": "metric", "value": key.split("[", 1)[0]}],
        })

print(f"Ensured {len(created_hosts)} hosts with trapper items")

# Feed history via zabbix_sender if available, else raw TCP sender protocol is complex;
# prefer docker exec into server/agent image that has zabbix_sender.
random.seed(42)
now = int(time.time())
lines = []
for host, _hostid in created_hosts:
    base = {
        "gg-web-01": 0.4,
        "gg-web-02": 0.9,
        "gg-app-01": 1.6,
        "gg-app-02": 2.2,
        "gg-db-01": 3.5,
        "gg-db-02": 4.1,
    }[host]
    for minutes_ago in range(120, 0, -1):
        clock = now - minutes_ago * 60
        cpu = max(0.01, base + random.uniform(-0.3, 0.8))
        mem = min(99.0, 35 + base * 8 + random.uniform(-5, 5))
        disk = min(99.0, 40 + base * 5 + random.uniform(-3, 3))
        lines.append(f"{host} system.cpu.load[all,avg1] {clock} {cpu:.4f}")
        lines.append(f"{host} vm.memory.util {clock} {mem:.2f}")
        lines.append(f"{host} vfs.fs.size[/,pused] {clock} {disk:.2f}")

payload_path = "/tmp/graph-grid-sender.txt"
with open(payload_path, "w", encoding="utf-8") as fh:
    fh.write("\n".join(lines) + "\n")
print(f"Wrote {len(lines)} trapper values to {payload_path}")

compose_dir = os.path.dirname(os.path.abspath(__file__))
compose_file = os.path.join(compose_dir, "docker-compose.yml")

def compose(*args):
    return subprocess.run(["docker", "compose", "-f", compose_file, *args], check=True)

# Send history (host networking → 127.0.0.1).
sent = False
try:
    subprocess.run(
        ["zabbix_sender", "-z", SENDER_SERVER, "-p", SENDER_PORT, "-T", "-i", payload_path],
        check=True,
    )
    sent = True
    print("Sent values with local zabbix_sender")
except (FileNotFoundError, subprocess.CalledProcessError):
    try:
        compose(
            "run", "--rm", "--entrypoint", "zabbix_sender",
            "-v", f"{payload_path}:/data/sender.txt:ro",
            "zabbix-agent",
            "-z", "127.0.0.1", "-p", "10051", "-T", "-i", "/data/sender.txt",
        )
        sent = True
        print("Sent values via zabbix_sender container to 127.0.0.1:10051")
    except Exception as exc:
        print("WARNING: could not send history values:", exc, file=sys.stderr)

# Register/enable module. Zabbix 7.0 expects relative_path = modules/<id>.
try:
    compose(
        "exec", "-T", "postgres", "psql", "-U", "zabbix", "-d", "zabbix", "-v", "ON_ERROR_STOP=1", "-c",
        """
        INSERT INTO module (moduleid, id, relative_path, status, config)
        SELECT COALESCE(MAX(moduleid),0)+1, 'graph_grid', 'modules/graph_grid', 1, '[]'
        FROM module
        WHERE NOT EXISTS (SELECT 1 FROM module WHERE id = 'graph_grid');
        UPDATE module
        SET relative_path = 'modules/graph_grid', status = 1
        WHERE id = 'graph_grid';
        """,
    )
    print("Module graph_grid registered at modules/graph_grid and enabled")
except Exception as exc:
    print("WARNING: could not register module via SQL:", exc, file=sys.stderr)
    print("Enable it in Administration → General → Modules (Scan directory)")

print("Seed complete.")
PY
