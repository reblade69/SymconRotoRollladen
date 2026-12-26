# SymconRotoRollladen

> [!CAUTION]
> **Always back up your Symcon system before installing!**

[Deutsch](README.md) | **English**

IP-Symcon module for **Roto radio roller shutters** on a **Mediola gateway**: up, down, stop and intermediate positions in percent. Commands go straight to the gateway on your home network, **no cloud**.

---

## Contents

1. [Requirements](#requirements)
2. [Installation in Symcon](#installation-in-symcon)
3. [Setup](#setup)
4. [Variables](#variables)
5. [Good to know](#good-to-know)
6. [PHP commands](#php-commands)
7. [Troubleshooting](#troubleshooting)
8. [Internals](#internals)
9. [Changes](#changes)
10. [Origin](#origin)
11. [Disclaimer](#disclaimer)

---

## Requirements

- IP-Symcon 6.0 or later
- A Mediola gateway on your home network that accepts commands at `http://<address>/cmd`. Developed with an AIO GATEWAY V6 E, firmware 1.26.4
- The shutters are already paired with the gateway (e.g. using AIO CREATOR NEO) and listed there with type `BK`

Gateways that require a password or key for commands are not supported.

Tip: give the gateway a fixed IP address in your router. The Mediola program ConfigTool NEO shows the address.

## Installation in Symcon

> **Important:** Back up your Symcon system before installing.

1. Open the console → **Core Instances → Modules → Add**
2. Enter the address: `https://github.com/reblade69/SymconRotoRollladen`

Update: click "Update" next to the entry in **Modules**.

## Setup

Create one instance per shutter. The module's user interface and variable names are in German.

1. **Add object → Instance → "Roto Rollladen (Mediola)"**
2. Enter the address of the gateway and apply.
3. Click **Rollläden am Gateway suchen** (search shutters). A list of shutter IDs appears.
4. Enter one ID and apply.
5. Use **Hoch** (up), **Stopp** (stop) and **Runter** (down) to check which shutter it is and whether the direction is right.
6. Measure the travel times and enter them.

| Field | Meaning |
|---|---|
| Adresse des Mediola-Gateways | IP address or name, without `http://` |
| Rollladen-ID | shutter ID, 8 characters, e.g. `01123456` |
| Fahrzeit ganz hoch | seconds from fully closed to fully open, default 20 |
| Fahrzeit ganz runter | seconds from fully open to fully closed, default 15 |
| Hoch und runter vertauschen | swap up and down, if the shutter moves the wrong way |

## Variables

| Variable | Meaning |
|---|---|
| Fahren | open, stop, close |
| Position | 0 % = open, 100 % = closed. Can be set in percent |

## Good to know

- **The position is calculated, not measured.** The shutters send no feedback. Using the hand-held remote does not change the display in Symcon.
- **Intermediate positions always move fully up first**, then down for the matching share of the travel time. The result is right even if the display was wrong before.
- While moving, "Position" already shows the target. After a stop it shows the position estimated from the travel time.
- 50 % means half the travel time, which is not necessarily half the window height.
- To move several shutters together, use a script as shown below. The module sends the commands one after another.
- If Symcon restarts during an intermediate move, the next command is missing. The shutter then runs to its end stop.

## PHP commands

```php
RequestAction($PositionID, 70);        // move to 70 % closed
RequestAction($MoveID, 0);             // 0 = open, 2 = stop, 4 = close
echo ROTO_Search(int $InstanceID);     // list the shutter IDs known to the gateway
```

Example, two shutters to 50 % together:

```php
foreach ([$PositionLeftID, $PositionRightID] as $id) {
    RequestAction($id, 50);
}
```

## Troubleshooting

- **The search finds nothing:** Does `http://<address>/cmd?XC_FNC=getstates` show a list with `"type":"BK"` in a browser?
- **"Das Mediola-Gateway hat den Befehl nicht angenommen"** (gateway did not accept the command): See the message log and the debug window of the instance for the cause.
- **No error, but the shutter does not move:** The gateway only confirms that it received the command, not the movement. Check the ID and the radio range.
- **Intermediate positions are off:** Measure the travel times again. Better set the time for moving up slightly too long than too short.

## Internals

`RotoRollladen` → HTTP → Mediola gateway → radio → shutter

Command: `/cmd?XC_FNC=SendSC&type=BK&data=01<ID><command>` with `01` = up, `00` = down, `02` = stop

Self-test without Symcon: `php tests/run.php`

## Changes

| Version | Change |
|---|---|
| 1.0 | First version |

## Origin

This module was developed by Reblade together with **Claude** (AI assistant by Anthropic).
Concept, testing on a real system and release are Reblade's; large parts of the code and documentation
were written by Claude.

## Disclaimer

Use this module **at your own risk**. The software is provided "as is", **without warranty of any
kind**, express or implied, including but not limited to the warranties of merchantability, fitness
for a particular purpose and non-infringement.

To the extent permitted by law, the authors accept **no liability** for any damage arising from the
use of, or inability to use, this module – such as crashes, malfunctions or data loss in IP-Symcon, or
disruptions of or damage to shutters, windows or the gateway. Commands to the shutters are sent without
further confirmation; the module detects neither obstacles nor open windows. Please back up your Symcon
installation before installing.

This is not an official product of the Roto Frank group, mediola – connected living AG, Symcon GmbH or
Anthropic. All trademarks belong to their respective owners.
