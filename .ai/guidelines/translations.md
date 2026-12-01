## Translatable strings

* Every string that a user can see must be translatable. Wrap it in `__()`.
* This includes labels, headings, help text, placeholders, tooltips, notifications, validation messages,
  error messages that the UI shows, enum labels, `aria-label` and `title` attributes, and text in Blade views.
* In Blade, write `{{ __('Text') }}`. Do not put plain text between tags.
* Use placeholders for values: `__('Alert at :price', ['price' => $price])`. Do not join translated parts
  with `.`, because other languages use a different word order.
* Use `trans_choice()` for text that changes with a count: `trans_choice(':count listing|:count listings', $count, ['count' => $count])`.
* An enum `label()` method returns `__('Label')`. A constant array of labels holds plain English, and the view
  translates each label when it shows it: `{{ __($label) }}`.
* `makeSection()` translates its title. Do not wrap the title again.
* Do not translate brand and product names, such as OpenAI or Amazon, or values that code reads, such as
  array keys, config keys, URLs and log messages.
* The German translations are in `lang/de.json`. The keys are the English strings.
