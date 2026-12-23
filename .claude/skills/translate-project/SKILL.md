---
name: translate-project
description: Translate a software project's user-facing text into one or more languages so it reads as if it was written in them, and make sure the project really serves those languages. Use this whenever the user wants to translate, localize or internationalize an app, library, website or email templates, add or update a language or locale, fill in missing translations, set up i18n for new languages or right-to-left support, or fix translations that users find wrong, stiff or machine-made, in any framework and file format (JSON, YAML, PO, XLIFF, ARB, .strings), even if they only say "add German" or "support Arabic".
metadata:
  internal: true
---

# Translate a project

Two things make a translated app feel broken: text that reads like a translation, and languages that are set up
almost right (raw keys, English fragments, a crash on the count 5). The steps below exist to prevent both.

Scale the process to the job. One language, or a small file: do it all yourself. Several languages with a hundred
strings or more: write the brief once and give each language its own agent.

## 1. Learn how this project does translations

Find the source files, how the code looks texts up, and any rules the project has written down (CLAUDE.md,
CONTRIBUTING, docs). Then settle these, by reading the framework's installed code or running a few lines, because
documentation and memory are often wrong about them:

- **Locale codes.** Which code must the file have, and which must the app enable? They can differ where a dependency
  only ships `pt_BR` or `zh_CN`. Traditional Chinese (`zh_TW`, `zh_Hant`) is its own translation.
- **Fallback.** What shows when a text is missing: English, a parent language, the raw key? A fallback hides gaps, so
  checks must look at the language's own file. `zh_TW` falling back to `zh` shows Simplified text and no error.
- **Plurals.** The syntax and which forms each language needs. A missing form can throw at runtime.
- **Registration.** Where languages are listed: config, language switcher, date library, tests, docs, changelog.
- **Other sources of text on the same pages.** Validation messages, login errors and widgets from dependencies often
  lack some languages. List what the project's pages show and fill only those gaps.

Also search templates and code for hardcoded text and for sentences joined from fragments. No translation can repair
those. Fix them when they are within what the user asked for; otherwise report them.

If the user did not name languages, propose a list with reasons, based on their market when it is known.

## 2. Set up the check before translating

`scripts/check_translations.py` compares each language with the source: missing and unknown keys, changed
placeholders, empty or untranslated text, and plural forms. It reads JSON, ARB and YAML:

```bash
uv run <skill>/scripts/check_translations.py en.json de.json ar.json    # plain python3 is enough for JSON
uv run <skill>/scripts/check_translations.py --help                      # pipe plurals, locale from a folder name
```

For other formats use the project's own linter (`msgfmt --check`, for example). If the project has a test suite and
will keep adding strings, add a small test there that does the same, so that a later change cannot forget a language.

Run the check once before any translation exists and see it fail for the new languages. A filter that matches nothing
also looks like a pass, so look for the number of texts or tests it reports.

## 3. Write the brief

Read `references/brief.md` and fill it in for this project: files, mechanics, and above all the traps, the texts whose
meaning is not visible in the file. For every short or ambiguous string (`Back`, `Open`, `Dismiss`, `Active`), find
where it is shown. For every placeholder that receives text rather than a name or number, find out what arrives there
and in which form. `expires in %time%` receives "2 hours" in its dictionary form, which is the wrong case in German,
Polish and Russian: the sentence has to be built around it.

`references/languages.md` has the form of address, plural forms and typical mistakes per language. Read the entries
for the languages at hand.

## 4. Translate

Work from the source language, never from another translation. A related language only shows how someone solved a trap.

With agents, start one per language in the same turn, each with the path of the brief, its language's notes, the exact
check command, and the rule to touch only its own language's files: no shared files, no git, no installs. Ask for a
report of glossary, uncertain strings, what was checked online, and the raw output of the check. If one of them
finds a mistake in the brief, tell the ones still running.

Send only the interface texts to online services, nothing about the user, the project or the machine.

## 5. Review

The check proves the files are complete. It says nothing about how they read, so read every language next to the
source yourself, even those you cannot judge fully. Look for:

- one term translated two ways, or two terms merged so that a sentence loses its sense
- a form of address that changes between texts
- "it" or "one of them" pointing at nothing, once a sentence stands alone on its page
- statuses that do not agree with their noun, or one key used for nouns of different gender
- the same mistake in several languages, which usually means the source text or the brief is at fault

Then render the texts that take placeholders with real values: counts 0, 1, 2, 5, 11, 21, 100, every unit of a
duration, a price. This finds crashes and wrong cases that no file comparison shows.

## 6. Check that the app serves it

- The page sets `lang` to the right tag. For Arabic, Hebrew, Persian or Urdu it also sets `dir="rtl"`, the styles
  mirror, and arrows point the right way. Look at a rendered page, including a phone number and an email address: they
  must keep their left-to-right order.
- A visitor really gets the language. Try detection with what browsers send, including a regional code alone
  (`de-DE`, `ar-AE`, `zh-HK`): several frameworks only match exact codes and fall back to English without a word.
- Dates, numbers and prices follow the language. Tests that format them must set the locale themselves, or they
  depend on the machine.
- Run the project's whole test suite and linters, and update every place found under Registration.

## 7. Report

Say which languages work and how to turn them on. Be exact about what was not verified: unless a person who speaks
the language read the text, say that nobody has, and suggest where such a review matters most. List the strings you
were unsure about, and problems in the source text or in dependencies that you left alone.

## Fixing existing translations

When users complain about a language, run the check first, then read the whole file as a native reader would before
changing anything: complaints name one string, but the cause is usually a habit running through the file (literal
translation, mixed address, wrong terms). Fix that habit everywhere, keep what is already good, and show the
user the notable changes with the reason.
