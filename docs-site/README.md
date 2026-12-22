# Datelark user documentation

The source of https://datelark.moussasaidi.dev/docs/, built with [Starlight](https://starlight.astro.build/) on Astro.

- Pages are Markdown files in `src/content/docs/`, one folder per sidebar section. The folder decides the section; `sidebar.order` in each page's front matter decides the order.
- Screenshots live in `src/assets/screens/` and are linked with relative paths, so Astro resizes them.
- The GitHub Pages workflow builds this folder into `site/docs/` on every push to `main` that touches `docs-site/` or `site/`. CI builds it and checks internal links on every pull request.

## Work on it locally (Windows, macOS or Linux)

```bash
cd docs-site
npm ci
npm run dev      # http://localhost:4321/docs/
npm run build    # writes dist/
node bin/check-links.mjs dist
```

## Retake the screenshots

`bin/take-screens.mjs` fills the wp-env test site with sample events, takes every picture with Playwright and removes the samples again. From the repository's root folder, with the plugin built and `npm run test:env` running:

```bash
node docs-site/bin/take-screens.mjs                     # all of them
node docs-site/bin/take-screens.mjs view-day panel-when # only these
```

While it runs, the site's name and time zone change; they are put back at the end. Look at each picture before you commit it. Contact details in the samples are made up: keep real names, emails and phone numbers out of the pictures.

## Writing rules

- Use the exact labels the plugin shows (menu items, buttons, settings), in bold.
- Short sentences, numbered steps for tasks, a table for settings.
- Say "New in 1.x" on features newer than 1.0.
- Never copy wording from The Events Calendar's documentation.
