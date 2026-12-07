# CLAUDE.md (skills)

Rules for writing the agent skills in this folder. `AGENTS.md` is a symlink to this file, so Codex,
Cursor, Copilot and other agents read the same rules. The repository-wide rules in the root
`CLAUDE.md` still apply to everything outside `skills/`.

## What this folder is

Published agent skills that help developers build their own Symfony applications on SolidWorx
Platform. The audience is a developer using the platform through their AI agent. A skill is not
documentation of the platform's internals and not a tool for working on the platform itself.

Every skill lives in `skills/<name>/` and follows the
[Agent Skills specification](https://agentskills.io/specification). That one folder serves every agent;
the manifests at the repository root only tell each tool where to find it.

```text
skills/<name>/SKILL.md            the skill (required)
skills/<name>/references/*.md     detail the agent reads on demand (optional)
skills/<name>/scripts/            code the agent runs (optional)
skills/<name>/assets/             templates and files the skill copies (optional)
skills/<name>/evals/evals.json    realistic prompts and the expected outcome (optional)
skills/README.md                  user-facing install guide and the skills table
.claude-plugin/marketplace.json   Claude Code marketplace; the repo root is the "solidworx-platform" plugin
plugin.json                       Agent Plugins manifest read by Codex and Cursor
gemini-extension.json             Gemini CLI extension manifest
scripts/skills.py                 new / validate / package
.github/workflows/agent-skills.yml  validate on every PR; attach zips to each release
```

Skills are discovered from `skills/` by every tool, so adding a skill never touches a manifest. Do not
add per-agent copies of a skill, a `skills` field to a manifest, or agent-specific folders such as
`.cursor/skills`. Do not rename the Claude marketplace to `agent-skills`; Claude Code reserves that
name. Do not add `commands/`, `agents/`, `hooks/` or `.mcp.json` to the repository root: the root is
the plugin, so every agent that installs it would pick them up.

## Adding a skill

1. `python3 scripts/skills.py new <name> "<description>"`. It creates `skills/<name>/SKILL.md` from a
   template and adds a row to the table in `skills/README.md`.
2. Write the skill (see below).
3. Edit the README row so the "What it does" column is one plain sentence a user can scan.
4. `python3 scripts/skills.py validate` must pass. CI runs the same check.
5. Test it in at least one agent (see "Testing a skill").

Changing or removing a skill follows the same rules: the README table must match `skills/` exactly,
and the validator fails if a row points at a missing skill or a skill has no row.

## Keep skills in step with the code

Skills live next to the code they teach, so a change to the platform and the skill that teaches it
land in the same pull request. Before changing a config key, a public class, an attribute, a Twig
function or a route that an application uses, grep `skills/` for it and update every skill that
mentions it.

## Requirements for every skill

**Frontmatter.** Only the fields in the spec: `name`, `description`, and optionally `license`,
`compatibility`, `metadata`, `allowed-tools`. Put anything custom under `metadata`.

- `name`: lowercase letters, digits and single hyphens, 1-64 characters, equal to the folder name.
  Prefix it with `solidworx-` so it stays unambiguous next to a user's other skills
  (`solidworx-add-plan-feature`, not `add-plan-feature`).
- `description`: at most 1024 characters, written in the third person. It is the only part an agent
  sees before deciding to load the skill, so say what the skill does *and* when to use it, naming the
  words a user would actually type ("tenant", "subscription", "2FA", "Tabler", "platform.yaml"). Say
  when *not* to use it if a neighbouring skill is easy to confuse with it.
- `compatibility`: state the platform version the skill targets, e.g.
  `solidworx/platform 0.4+, PHP 8.4+, Symfony 8.1+`.

**Body.**

- Under 500 lines. Move long reference material (option tables, full examples, variants) into
  `references/` and link to it from `SKILL.md` with a relative link, saying when to read it.
- Write instructions for the agent, in the imperative: what to check in the user's project first, the
  steps in order, and how to confirm the result. End with a short checklist the agent runs before it
  says it is done.
- Detect before you assume. Tell the agent how to find the platform version
  (`composer show solidworx/platform`), which bundles are enabled, and the existing `platform.yaml`,
  and branch on what it finds.
- Every code sample must run against the platform version the skill targets. Check it against the
  source in `src/Bundle/` and the docs in `docs/src/content/docs/`, not from memory.
- Teach the application developer's side: config in `platform.yaml`, attributes, extension points and
  Twig components. Do not teach the platform's own coding rules (the root `CLAUDE.md`) unless the user's
  application needs them.
- Never put real credentials, API keys or webhook secrets in a skill. Use placeholders and tell the
  agent to read secrets from the environment.
- Scripts under `scripts/` must be safe to run unattended: no network calls the skill does not explain,
  nothing that writes outside the user's project, and a `--help` that says what they do.
- One skill, one job. If a skill grows a second unrelated workflow, split it.

## Testing a skill

The validator checks structure only. Before opening a pull request, install the skill locally and
give an agent a realistic request that should trigger it, in a throwaway application that requires
`solidworx/platform` (`scripts/test-app.sh` builds one):

- Claude Code: `claude --plugin-dir /path/to/platform`, or copy the folder to
  `<project>/.claude/skills/`.
- Other agents: `npx skills add /path/to/platform --skill <name>` from inside the test project, or copy
  the folder to `<project>/.agents/skills/`.

Check that the agent picks the skill up from the description alone, follows it, and ends with working
code. Also try one request that should *not* trigger it.

## Releasing

Skills are released with the platform. The version in `plugin.json` and `gemini-extension.json` must
match each other (the validator enforces it) and the platform release they ship with.

1. Bump both versions to the new platform version in the release pull request.
2. Tag `X.Y.Z` and publish the GitHub release as usual.
3. The `agent-skills` workflow runs `scripts/skills.py package` and attaches one zip per skill to the
   release, which is what Claude.ai and ChatGPT users upload.

Claude Code, Gemini CLI and the `skills` CLI install straight from the default branch, so anything
merged is live for them immediately. Keep the skills on `main` correct for the code on `main`.

## Writing style

Plain language, the action first, a caveat only where a user would otherwise get it wrong. Comments in
scripts are minimal and never narrate a change or refer to a discussion.
