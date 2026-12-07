---
title: "AI agent skills"
description: "Install the SolidWorx Platform agent skills in Claude, Codex, Cursor, Gemini CLI, Copilot and other AI coding agents."
---

SolidWorx Platform ships [Agent Skills](https://agentskills.io) that teach AI coding agents how to build
applications on the platform. They live in the
[`skills/`](https://github.com/SolidWorx/platform/tree/main/skills) folder of the platform repository and
work in any agent that supports the open standard.

## Install

Pick the route for your agent:

| Agent | Command |
|-------|---------|
| Most agents (`skills` CLI, Node.js 22.20+) | `npx skills add SolidWorx/platform` |
| Claude Code | `/plugin marketplace add SolidWorx/platform`, then `/plugin install solidworx-platform@solidworx` |
| Gemini CLI | `gemini extensions install https://github.com/SolidWorx/platform` |
| Any agent, by hand | `cp -r vendor/solidworx/platform/skills/<name> .agents/skills/` |
| Claude.ai, Claude Desktop, ChatGPT | Upload the skill's zip from the [latest release](https://github.com/SolidWorx/platform/releases/latest) |

Copying from `vendor/` gives you the skills that match the platform version your application runs.
The other routes track the `main` branch.

The [skills README](https://github.com/SolidWorx/platform/tree/main/skills#readme) lists every skill and
has the full install options.

## Contributing a skill

Read [`skills/CLAUDE.md`](https://github.com/SolidWorx/platform/blob/main/skills/CLAUDE.md) first. Then,
from the repository root:

```bash
python3 scripts/skills.py new solidworx-<name> "<what it does and when to use it>"
python3 scripts/skills.py validate
```
