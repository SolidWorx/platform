# SolidWorx Platform agent skills

Skills that teach AI coding agents how to build Symfony applications on
[SolidWorx Platform](https://github.com/SolidWorx/platform): authentication and 2FA, multi-tenancy,
SaaS plans and subscriptions, in-app notifications, data grids, licensing add-ons and the Tabler UI.

Each skill is a folder with a `SKILL.md` file in the open [Agent Skills](https://agentskills.io) format,
so the same files work in Claude, Codex, Cursor, Gemini CLI, GitHub Copilot and the other agents that
support the standard. An agent loads only a skill's name and description up front and reads the rest
when your request matches it.

## Skills

<!-- skills:start -->
| Skill | What it does |
|-------|--------------|
| [`solidworx-install`](solidworx-install/) | Adds SolidWorx Platform to a new or existing Symfony app and gets a styled login working: kernel, platform.yaml, User entity, security, frontend build and a first user |
| [`solidworx-security`](solidworx-security/) | Turns on and fixes two-factor authentication, password reset, email verification, password rules, access rules and extra firewalls in a platform app |
| [`solidworx-multi-tenancy`](solidworx-multi-tenancy/) | Turns on workspaces (tenants) and scopes entities to them: tenant-aware entities, members, the switcher, workspace limits, background jobs and moving an app's own company scoping onto the platform |
| [`solidworx-ui`](solidworx-ui/) | Builds pages, menus and branding in a platform app: layouts, page headers, sidebar and profile menu entries, Ui components, logo and brand colours, and the app's own SCSS and Stimulus controllers |
| [`solidworx-saas`](solidworx-saas/) | Adds paid plans to a platform app: plans, subscriptions per user or workspace, LemonSqueezy checkout and webhooks, upgrades and downgrades, trials, and per-plan limits and feature flags |
| [`solidworx-notifications`](solidworx-notifications/) | Adds an in-app inbox to a platform app: the navbar bell, corner cards and urgent banners, notifications sent from your own code to a user or a workspace, and release and security notices from a signed feed |
| [`solidworx-datagrid`](solidworx-datagrid/) | Lists records in a platform app as searchable, sortable, exportable tables: columns, filters, who sees which rows, row and bulk actions, paging for very large tables, and saved columns |
<!-- skills:end -->

## Install

### Any agent: the `skills` CLI

The quickest route for most agents. It detects which agents you have installed and copies the skills
into each one's skills folder. Needs Node.js 22.20 or later.

```bash
npx skills add SolidWorx/platform              # pick skills and agents interactively
npx skills add SolidWorx/platform --list       # see what is available
npx skills add SolidWorx/platform --skill <name> -a claude-code
```

Add `-g` to install for your user instead of the current project.

### Claude Code

Install as a plugin, so `/plugin` keeps the skills up to date:

```text
/plugin marketplace add SolidWorx/platform
/plugin install solidworx-platform@solidworx
```

### Gemini CLI

```bash
gemini extensions install https://github.com/SolidWorx/platform
gemini extensions update solidworx-platform    # later, to pick up new skills
```

### Codex, Cursor, GitHub Copilot, OpenCode, Windsurf and others

Use the `skills` CLI above. To install by hand, copy a skill folder into your project's
`.agents/skills/` directory, which most agents read (Claude Code reads `.claude/skills/`).

The skills also ship inside the Composer package, so you can copy the ones that match the platform
version your application runs:

```bash
cp -r vendor/solidworx/platform/skills/<name> .agents/skills/
```

### Claude.ai, Claude Desktop and ChatGPT

These apps take a skill as a zip upload. Download the skill's zip from the
[latest release](https://github.com/SolidWorx/platform/releases/latest) and upload it from the Skills
section of the app's settings. Upload one zip per skill.

## Contributing

Read [CLAUDE.md](CLAUDE.md) before adding or changing a skill; it lists what every skill needs. In
short, from the repository root:

```bash
python3 scripts/skills.py new <name> "<what it does and when to use it>"
# write skills/<name>/SKILL.md
python3 scripts/skills.py validate
```

Skills run with the permissions of whoever installs them. Read a skill's `SKILL.md` and any scripts it
ships before installing it, here or anywhere else.
