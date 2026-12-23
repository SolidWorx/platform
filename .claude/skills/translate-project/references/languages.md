# Language notes

Defaults for business and consumer software. A project's existing style wins over them. "Forms" are the CLDR plural
categories for whole numbers; ICU and i18next also want `other`. gettext, Symfony and Laravel use a numbered or
piped list whose length can differ, so check the framework (Symfony: ar 6, pl/ru/uk/cs 3, tr/ja/ko/zh/vi/id/th 1).

| Language | Address | Forms | Watch for |
| --- | --- | --- | --- |
| Arabic `ar` | direct, avoid gender via verbal nouns | zero one two few many other | right to left; one and two usually drop the number; ، ؛ ؟ |
| Bengali `bn` | আপনি | one other | polite verb endings; common English loanwords are normal in software |
| Chinese, Simplified `zh_CN` | 您 (or 你 for casual products), often dropped | other | full-width punctuation; mainland terms (登录, 链接, 账号) |
| Chinese, Traditional `zh_TW` | 您, often dropped | other | Taiwanese terms (登入, 連結, 帳號, 儲存, 裝置), never converted characters; 「」 |
| Czech `cs` | vy | one few other | declension around placeholders |
| Danish `da`, Norwegian `nb`, Swedish `sv` | du | one other | compounds as one word |
| Dutch `nl` | je (u in formal fields) | one other | compounds as one word; singular unit after a number (2 uur, 3 jaar) |
| Finnish `fi` | passive or sinä, no te | one other | case endings on placeholders: rebuild the sentence |
| French `fr` | vous | one other | narrow no-break space before ? ! ; and inside « »; 0 is singular; infinitive buttons |
| German `de` | Sie (du for casual products) | one other | case after prepositions; compounds; „…“; infinitive buttons |
| Hebrew `he` | plural or impersonal | one two other | right to left; avoid gendered imperatives |
| Hindi `hi` | आप | one other | everyday Hindi with usual loanwords, no heavy Sanskrit terms |
| Indonesian `id` | Anda | other | no plural by doubling after a number |
| Italian `it` | tu | one other | statuses agree with the noun; imperative or infinitive buttons, not both |
| Japanese `ja` | none; です/ます | other | no あなた; nouns or する-verbs on buttons; durations are か月, not 月 |
| Korean `ko` | none; 하세요 or 합니다 | other | particles after placeholders (을/를, 이/가): rebuild the sentence |
| Persian `fa` | شما | one other | right to left; zero-width non-joiner |
| Polish `pl` | 2nd person without pronoun, no Pan/Pani | one few many | past tense genders the user; imperative buttons; „…” |
| Portuguese, Brazil `pt_BR` | você | one other | Brazilian terms (usuário, tela, arquivo); European Portuguese differs |
| Romanian `ro` | dvs. or 2nd person, one of them | one few other | "de" from 20 up (20 de zile) |
| Russian `ru` | вы, lower case | one few many | case after prepositions; infinitive buttons; «…» |
| Spanish `es` | usted or tú, one of them | one other | ¿ ¡; neutral words when serving Spain and Latin America |
| Thai `th` | คุณ, often dropped | other | no spaces between words; no full stop |
| Turkish `tr` | siz | one other | suffixes on placeholders and names: rebuild the sentence; ı/i in upper case; no plural after a number |
| Ukrainian `uk` | ви, lower case | one few many | no Russian calques; infinitive buttons; «…» |
| Vietnamese `vi` | bạn, often dropped | other | no các/những after a number; one tone-mark style |

A language not listed here: look up its CLDR plural rules and the style of a large product localized into it.
