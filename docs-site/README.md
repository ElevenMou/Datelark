# Datelark user documentation

The source of https://elevenmou.github.io/Datelark/docs/, built with [Starlight](https://starlight.astro.build/) on Astro.

- Pages are Markdown files in `src/content/docs/`, one folder per sidebar section. The folder decides the section; `sidebar.order` in each page's front matter decides the order.
- Screenshots live in `src/assets/screens/` and are linked with relative paths, so Astro resizes them.
- The GitHub Pages workflow builds this folder into `site/docs/` on every push to `main` that touches `docs-site/` or `site/`. CI builds it and checks internal links on every pull request.

## Work on it locally (Windows, macOS or Linux)

```bash
cd docs-site
npm ci
npm run dev      # http://localhost:4321/Datelark/docs/
npm run build    # writes dist/
node bin/check-links.mjs dist
```

## Writing rules

- Use the exact labels the plugin shows (menu items, buttons, settings), in bold.
- Short sentences, numbered steps for tasks, a table for settings.
- Say "New in 1.x" on features newer than 1.0.
- Never copy wording from The Events Calendar's documentation.
