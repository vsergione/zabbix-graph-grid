# Zabbix Graph Grid

Dynamic dashboard widget that shows the same metric for every host in a group (or matching tags) as a grid of visualizations. Hosts added to the group or tagged later appear automatically — no per-host widgets.

![Line graph grid](docs/screenshots/viz-line.png)

## Features

- **Dynamic host set** from host groups, host tags (And/Or + operators), optional host name pattern, optional explicit hosts, and dashboard **Override host** / Host navigator communication (`_hostids` / `_hostgroupids`).
- **Item selection** by item key or item name pattern (wildcards), with optional item tags.
- **One item per host per cell.** If several items match on a host, the first match after sorting by resolved item name (ascending) is used — no multi-item aggregation.
- **Visualization types:** line graph (dashboard time period), sparkline + current value, gauge, single value, status tile (honeycomb-like), horizontal bar.
- **Shared thresholds** (value → color), units, decimals, min/max for gauge and bar.
- **Layout:** fixed columns or auto-fit by minimum cell width; sort by host name or value; max hosts; optional host name and problem severity badge.
- **Cell click** opens the item graph, latest data, or host view (native Zabbix URLs) and broadcasts host/item IDs to other widgets.
- Vanilla JS + SVG rendering; respects Zabbix light/dark themes via CSS variables and theme fallbacks.
- Data loaded with the current user’s permissions through Zabbix PHP API / `Manager::History` (batched last values and history/trends aggregation — no N+1 history queries).

## Requirements

- **Zabbix 7.0 LTS** (or newer 7.x) frontend with the module system (`manifest_version` 2).
- PHP modules already provided by the Zabbix frontend package.
- Numeric items (`float` / `uint64`) for visualizations. Non-numeric matches are ignored.

## Install

1. Copy this directory into the Zabbix frontend modules path as `graph_grid`
   (for example `/usr/share/zabbix/modules/graph_grid` — Zabbix stores the module row as `relative_path = modules/graph_grid`).
2. In the UI: **Administration → General → Modules → Scan directory**.
3. Enable **Graph Grid**.
4. Open a dashboard → **Add** → choose **Graph Grid**.

Or install from a release zip:

```bash
./scripts/package.sh
# unpack dist/graph_grid-*.zip into the modules directory, then Scan directory + Enable
```

### Demo stack (Docker)

```bash
cd docker
docker compose up -d
./seed.sh
```

- UI: http://127.0.0.1:8080 — `Admin` / `zabbix`
- Restricted user: `ggviewer` / `GraphGrid.1` (read-only on the demo host group)

The compose file bind-mounts this repository into the web container as the `graph_grid` module.

## Configuration reference

| Setting | Description |
| --- | --- |
| Host groups | Multi-select. Subgroups are included. |
| Hosts | Optional multi-select; can also be filled from Host navigator / other widgets. |
| Host tags | Native tag filter with And/Or evaluation. |
| Host name pattern | Wildcard search on visible host name. |
| Override host | Dashboard host selector / compatible widget reference. When set, only that host is shown. |
| Item match | Match by **item key** or **item name**. |
| Item pattern | Wildcard pattern (e.g. `system.cpu.load[all,avg1]` or `CPU*`). Required. |
| Item tags | Optional item tag filter. |
| Visualization | Line / Sparkline+value / Gauge / Single value / Status tile / Horizontal bar. |
| Time period | Defaults to the dashboard time selector (`use_time_selector`). Used for line and sparkline series; trends are chosen automatically for long periods. |
| Thresholds | Shared colour thresholds for all visualization types. |
| Units / decimals | Override item units; decimal places for numeric formatting. |
| Min / Max | Scale for gauge and horizontal bar. |
| Layout | Fixed columns (1–12) or auto-fit using min cell width. |
| Sort by | Host name or current value, ascending or descending. |
| Max hosts | Cap on cells (default 48, max 200). |
| Show host name | Header label on each cell. |
| Show problem severity badge | Highest problem severity for the host (0–5). |
| Show hosts in maintenance | Include hosts currently in maintenance. |
| On cell click | Open item graph, latest data, or host view. |

## Screenshots

| Visualization | Preview |
| --- | --- |
| Line graph | ![line](docs/screenshots/viz-line.png) |
| Sparkline + value | ![sparkline](docs/screenshots/viz-sparkline.png) |
| Gauge | ![gauge](docs/screenshots/viz-gauge.png) |
| Single value | ![value](docs/screenshots/viz-value.png) |
| Status tile | ![status](docs/screenshots/viz-status.png) |
| Horizontal bar | ![bar](docs/screenshots/viz-bar.png) |
| Dark theme | ![dark](docs/screenshots/theme-dark.png) |

## Limitations

- Only numeric item types are rendered.
- Multiple matching items on one host → **first match** by name (documented above); no aggregate-of-matches mode yet.
- Line/sparkline series use aggregated history/trends points (not every raw history sample) for performance.
- Problem badges use active triggers; suppressed/maintenance nuances follow the Trigger API defaults used by the widget.
- Very large host sets should use **Max hosts** and tight filters; the UI hard-caps at 200 cells.
- Packaging zip excludes `docker/`, `docs/`, and `scripts/` from the installable module tree except that README/LICENSE are kept in the zip for operators.

## Packaging

```bash
./scripts/package.sh
```

Produces `dist/graph_grid-<version>.zip` with a top-level `graph_grid/` directory ready to copy into the modules path.

## License

MIT — Copyright (c) 2026 Sergiu Voicu.

Zabbix itself is licensed under AGPL-3.0. This repository is original module code (not a fork of a built-in widget). MIT keeps redistribution simple for an independent module; when you ship Zabbix together with the module, Zabbix’s AGPL terms still apply to the Zabbix components.

## Author

Sergiu Voicu — https://github.com/vsergione/zabbix-graph-grid
