# Brief template

Copy this, replace the parts in angle brackets, and delete what does not apply. One brief serves all languages; what
differs per language goes in the task of that language.

---

# Translating <project> into one language

<What the product is, who reads the text, and which parts of it the text covers.>
The bar: a native speaker must not be able to tell it was translated.

## Files

<Source files and the file to create for each. Extra texts from dependencies, with the list of what is missing.>

## Mechanics

- Same keys, nesting and order as the source file. <indent, quoting and escaping rules of the format>
- Keep every placeholder exactly (<the project's syntax>), placed where the grammar wants it.
- Plurals: <syntax>. Provide every form the language needs, also where the source has none but takes a count.

## Context and traps

- Before translating a short string, look at where it is shown: button, heading, badge, label or tooltip?
- <placeholder>: receives <what, in which form>. The sentence must be right for every value.
- <source term> means <what it means in this product>.
- <terms that are synonyms in the source, or that must stay apart>
- Stay as they are: <product names, code, the example email address>.

## Style

- Use the terms people know from the localized versions of <Google, Microsoft, Apple, GitHub, or the big products of
  this field>, not literal ones.
- Translate the meaning. Rebuild the sentence the way someone would write it from scratch; split or merge sentences
  where that reads better.
- Buttons take the form that software in the language uses, the same one everywhere.
- One term, one translation, across all files. One form of address.
- Native punctuation, quotation marks, spacing and capitalisation. English title case is English only.
- About as short as the source on buttons, badges and labels.
- Do not gender the user where the language offers a natural way around it.

## Work

1. Read all source files and the context of the strings.
2. Fix a glossary of the recurring terms. Check doubtful ones in localized help pages of well-known products. Machine
   translation is a second opinion, never the source.
3. Write the files.
4. Read each file on its own, without the source beside it, and rewrite what is stiff, ambiguous or odd. Then compare
   with the source for lost or added meaning.
5. Run <exact command, tested by you> until it passes. It must report <number> texts or tests; no output is not a pass.

Touch only the files of your language. No git, no installs. Report mistakes in the source or the check instead of
fixing them.

## Report

Glossary (10 to 15 terms), form of address, strings you are unsure about and why, anything in the source that prevents
a correct translation, what you checked online, and the last line of the check's output.
