#!/usr/bin/env python3
# /// script
# dependencies = ["pyyaml"]
# ///
"""Compare translation files with their source: keys, placeholders, untranslated text, plural forms.

    check_translations.py en.json de.json ar.json
    check_translations.py locales/en/app.yaml locales/de/app.yaml
    check_translations.py --self-test

The language comes from the file name (messages.de.yaml, de.json, app_pt_BR.arb) or the folder (locales/de/app.json);
--locale sets it by hand for one file. Understands i18next and Rails plurals (key_one, key.one), ICU messages and
piped plurals ("one|other"). Laravel and Symfony expect fewer forms than CLDR in some languages: pass --pipes.
Exits 1 when a file has errors. Warnings do not fail.
"""
import argparse
import json
import re
import sys
from pathlib import Path

CATEGORIES = ("zero", "one", "two", "few", "many", "other")
DEFAULT = {"one", "other"}
FORMS = {
    **dict.fromkeys("id ja ko lo ms my th vi zh".split(), {"other"}),
    **dict.fromkeys("be pl ru uk".split(), {"one", "few", "many", "other"}),
    **dict.fromkeys("bs cs hr lt ro sk sr".split(), {"one", "few", "other"}),
    "ar": set(CATEGORIES), "cy": set(CATEGORIES), "he": {"one", "two", "other"},
    "ga": {"one", "two", "few", "many", "other"}, "lv": {"zero", "one", "other"}, "sl": {"one", "two", "few", "other"},
}
PIPES = {**dict.fromkeys("id ja ko lo ms my th tr vi zh".split(), 1),
         **dict.fromkeys("be bs cs hr lt lv pl ro ru sk sr uk".split(), 3), "ar": 6, "cy": 4, "ga": 3, "sl": 4}
PLACEHOLDER = re.compile(
    r"%%|%\w+%|%\{\w+\}|\$\{[^}]+\}|\{\{[^}]+\}\}|%(?:\d+\$)?[-+0-9.]*[sdifu@](?!\w)|(?<![\w:/]):[a-z]\w+|</?[a-zA-Z0-9]+[^<>]*>")
# "{1} one day|]1,Inf[ %count% days" (Symfony) and "[2,*] :count days" (Laravel): conditions, not placeholders.
INTERVAL = re.compile(r"(^|\|)\s*(?:\{-?\d+(?:,-?\d+)*\}|[\[\]][^\[\]|]*,[^\[\]|]*[\[\]])")
LOCALE = re.compile(r"^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})*$")


def load(path):
    text = Path(path).read_text(encoding="utf-8-sig")
    if Path(path).suffix in (".yaml", ".yml"):
        try:
            import yaml
        except ImportError:
            sys.exit("YAML needs PyYAML: run this with `uv run` instead of python3.")
        return yaml.load(text, Loader=yaml.BaseLoader) or {}
    return json.loads(text)


def flatten(node, prefix=""):
    items = node.items() if isinstance(node, dict) else enumerate(node) if isinstance(node, list) else None
    if items is None:
        return {prefix: "" if node is None else str(node)}
    flat = {}
    for key, value in items:
        if not str(key).startswith("@"):  # ARB metadata
            flat.update(flatten(value, f"{prefix}.{key}" if prefix else str(key)))
    return flat


def locale_of(path):
    path = Path(path)
    for part in [*reversed(path.stem.split(".")), *(m for m in re.findall(r"_([a-z]{2}(?:_[A-Z]{2})?)$", path.stem)), path.parent.name]:
        if LOCALE.match(part) and len(re.split("[_-]", part)[0]) == 2:
            return part
    sys.exit(f"Cannot tell the language of {path}; pass --locale.")


def icu(text):
    """Argument names and plural categories of an ICU message, or None when it is not one."""
    names, plurals = set(), []

    def message(i, depth):
        while i < len(text):
            if text[i] == "}" and depth:
                return i
            if text[i] == "{":
                i = argument(i + 1)
            i += 1
        if depth:
            raise ValueError("unbalanced braces")
        return i

    def argument(i):
        match = re.compile(r"\s*(\w+)\s*(?:,\s*(\w+)\s*)?").match(text, i)
        if not match:
            raise ValueError("not an argument")
        names.add(match[1])
        i = match.end()
        if match[2] not in ("plural", "selectordinal", "select"):
            end = text.find("}", i)
            if end < 0:
                raise ValueError("unbalanced braces")
            return end
        found = set()
        while True:
            branch = re.compile(r"[\s,]*(?:offset:\d+\s*)?(=?\w+)\s*\{").match(text, i)
            if not branch:
                break
            found.add(branch[1])
            i = message(branch.end(), 1) + 1
        if match[2] == "plural":
            plurals.append(found)
        end = re.compile(r"\s*\}").match(text, i)
        if not end:
            raise ValueError("unbalanced braces")
        return end.end() - 1

    message(0, 0)
    return names, plurals


def placeholders(text):
    text = INTERVAL.sub(r"\1", text)
    found = set(re.sub(r"\s+", "", p) for p in PLACEHOLDER.findall(text) if p != "%%")
    rest = PLACEHOLDER.sub("", text)
    try:
        names, plurals = icu(rest)
    except ValueError:
        return found | {"broken braces"}, []
    return found | {"{%s}" % n for n in names}, plurals


def split_plurals(flat):
    """Texts by key, and groups of plural keys: {base: {category: text}}."""
    groups = {}
    for key, text in flat.items():
        match = re.match(r"(.+)([._])(%s)$" % "|".join(CATEGORIES), key)
        if match and f"{match[1]}{match[2]}other" in flat:
            groups.setdefault(match[1], {})[match[3]] = text
    members = {k for k in flat if any(k[:-len(c) - 1] in groups and k.endswith(c) for c in CATEGORIES)}
    return {k: t for k, t in flat.items() if k not in members}, groups


def check(source, target, locale, pipes=False):
    errors, warnings = [], []
    language = re.split("[_-]", locale)[0]
    needed = FORMS.get(language, DEFAULT)
    source, source_groups = split_plurals(flatten(source))
    target, target_groups = split_plurals(flatten(target))

    def text(key, english, own, exact=True):
        want, _ = placeholders(english)
        have, plurals = placeholders(own)
        if not own.strip():
            if english.strip():
                errors.append(f"{key}: empty")
            return
        if have - want or (exact and want - have):
            errors.append(f"{key}: placeholders {sorted(have)} instead of {sorted(want)}")
        for found in plurals:
            if missing := needed - found - ({"zero"} if "=0" in found else set()) - ({"one"} if "=1" in found else set()):
                errors.append(f"{key}: plural lacks {sorted(missing)}")
        if own == english and len(re.findall(r"[^\W\d_]{2,}", PLACEHOLDER.sub("", english))) > 2:
            warnings.append(f"{key}: same as the source: {own!r}")
        if pipes and "|" in own and not re.match(r"\s*[{\[\]]", own):
            count, expected = len(own.split("|")), PIPES.get(language, 2)
            if count != expected:
                errors.append(f"{key}: {count} piped forms, {locale} needs {expected}")

    for key in source.keys() - target.keys():
        errors.append(f"{key}: missing")
    for key in target.keys() - source.keys():
        errors.append(f"{key}: not in the source")
    for key in source.keys() & target.keys():
        text(key, source[key], target[key])
    for base in source_groups.keys() - target_groups.keys():
        errors.append(f"{base}: missing (all plural forms)")
    for base in target_groups.keys() - source_groups.keys():
        errors.append(f"{base}: not in the source")
    for base in source_groups.keys() & target_groups.keys():
        for category in needed - target_groups[base].keys():
            errors.append(f"{base}: lacks the plural form {category!r}")
        for category, own in target_groups[base].items():
            # "One item left" may drop the number, so only the general form must hold every placeholder.
            text(f"{base} [{category}]", source_groups[base]["other"], own, exact=category == "other")
    return sorted(errors), sorted(warnings), len(target) + sum(map(len, target_groups.values()))


def self_test():
    en = {"a": "Hi {{ name }}", "n_one": "{{count}} day", "n_other": "{{count}} days",
          "i": "{n, plural, one {# file in {dir}} other {# files in {dir}}}", "p": "%count% a|%count% b", "e": "Save it all now"}
    ru = {"a": "Привет, {{name}}", "n_one": "{{count}} день", "n_few": "{{count}} дня", "n_many": "{{count}} дней",
          "n_other": "{{count}} дня", "i": "{n, plural, one {# файл в {dir}} few {# файла в {dir}} many {# файлов в {dir}} other {# файла в {dir}}}",
          "p": "%count% а|%count% б|%count% в", "e": "Сохранить всё"}
    assert check(en, ru, "ru", pipes=True) == ([], [], 8), check(en, ru, "ru", pipes=True)
    bad = {**ru, "a": "Привет, {{имя}}", "i": "{n, plural, one {# файл в {dir}} other {# в {dir}}}", "p": "%count% а|%count% б",
           "e": "Save it all now", "x": "?"}
    del bad["n_few"]
    errors, warnings, _ = check(en, bad, "ru", pipes=True)
    assert [e.split(":")[0] for e in errors] == ["a", "i", "n", "p", "x"], errors
    assert len(warnings) == 1, warnings
    assert check({"a": "50% off, {x}"}, {"a": "{x}: 50 % Rabatt"}, "de")[0] == []
    assert check({"a": "{0} none|{1} %count% day|]1,Inf[ %count% days"}, {"a": "{0} 無|]0,Inf[ %count% 天"}, "zh_TW", pipes=True)[0] == []
    assert check({"a": {"b": "x"}}, {}, "de")[0] == ["a.b: missing"]
    assert [locale_of(p) for p in ("m.pt_BR.yaml", "de.json", "app_ar.arb", "l/fr/app.json", "zh-Hant.json")] == ["pt_BR", "de", "ar", "fr", "zh-Hant"]
    print("self-test ok")


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("source", nargs="?")
    parser.add_argument("targets", nargs="*")
    parser.add_argument("--locale", help="language of the target, when the path does not say it")
    parser.add_argument("--pipes", action="store_true", help="texts with | are Symfony or Laravel plurals: check the number of forms")
    parser.add_argument("--self-test", action="store_true")
    args = parser.parse_args()
    if args.self_test:
        return self_test()
    if not args.targets:
        parser.error("give the source file and at least one translation")
    source, failed = load(args.source), False
    for path in args.targets:
        locale = args.locale or locale_of(path)
        if not Path(path).is_file():
            print(f"{path}: FILE MISSING")
            failed = True
            continue
        target = load(path)
        # Rails and some others wrap everything in the locale.
        roots = [next(iter(d)) if len(d) == 1 and LOCALE.match(str(next(iter(d)))) else None for d in (source, target)]
        pair = (source[roots[0]], target[roots[1]]) if all(roots) else (source, target)
        errors, warnings, count = check(*pair, locale, args.pipes)
        failed |= bool(errors)
        print(f"{path} ({locale}): {count} texts, {len(errors)} errors, {len(warnings)} warnings")
        for kind, lines in (("ERROR", errors), ("warning", warnings)):
            for line in lines:
                print(f"  {kind} {line}")
    return failed


if __name__ == "__main__":
    sys.exit(main())
