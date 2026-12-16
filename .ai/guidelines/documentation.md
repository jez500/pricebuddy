## Writing the user docs

The user docs are in `docs/docs/*.md` and build with VuePress. The sidebar is in
`docs/docs/.vuepress/config.js`. Follow these rules when you add or change a page.

### Put the common case first

* Order each page by how many users need the content. Start with what most users need.
* Put setup steps for special environments, workarounds and rare problems at the end of the page,
  under a heading such as "Advanced configuration" or "Troubleshooting", or in `faqs.md`.
* `installation.md` starts with the quick start, the first sign-in, next steps and updating.
  Do not add a section above these.

### Put content on the right page

* Settings that apply to all stores go in `stores.md`.
* A tip for one retailer goes in `store-recipes.md`, under the heading of its country.
  Do not add retailer sections to `stores.md`. A store preset change also goes in
  `store-recipes.md`.
* A problem and its fix goes in `faqs.md` when it affects only some installs.
* A new user-visible feature gets a short section in `features.md` that links to its detail page.
* Each PriceBuddy tool (browser extension, Home Assistant, CLI) has its own page. When you add a
  tool, add it to the sidebar, the "PriceBuddy tools" table in `README.md` and `features.md`.
* Every page in `docs/docs` must be in the sidebar in `docs/docs/.vuepress/config.js`, or be
  removed.

### Keep the README short

* `README.md` is the GitHub landing page. It sells the project and shows the quick start.
* Put install variants, deploy buttons and detailed setup in the docs, and link to them.
* The README header is the square icon (`public/images/icon-256.png`, 40 px) and the
  name as text, so that it works in light and dark mode. Do not use a logo image with
  dark text.

### Keep the docs accurate

* Check each UI label, menu path, setting name, env var and command against the code before you
  write it. Use the label that `__()` gets in the code.
* When a change renames a label, a setting or a command, search `docs/docs` and `README.md` for
  the old name and update every match.
* Link to the documentation of the framework version in `composer.json`, for example
  `https://laravel.com/docs/13.x/`.
