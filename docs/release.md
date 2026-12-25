# Releasing Datelark

How a version goes from the `main` branch to a GitHub release and, once the plugin is approved there, to WordPress.org.

## 1. Before the release

1. Set the new version everywhere: the `Version:` line and `DATELARK_VERSION` in `datelark.php`, `Stable tag:` in `readme.txt`, `npm version x.y.z --no-git-tag-version`, and `"version"` in each `src/blocks/*/block.json`. `tests/php/VersionTest.php` fails if any of them disagree.
2. Put the version's changes in `== Changelog ==` and `== Upgrade Notice ==` (300 characters at most) in `readme.txt`, and add the full list to `changelog.txt`. `readme.txt` holds the current version only, so it stays under the 10 KB WordPress.org asks for.
3. If the screens changed, take new store screenshots: start the tests site (`npm run test:env`), then run `npm run screenshots`. It writes `.wordpress-org/screenshot-1.png` to `screenshot-5.png`.
   The version on the website and on the first page of the user guide needs no step: the "Landing page" workflow takes it from `package.json`, and the Pro version from the newest entry under "Datelark Pro" in `docs-site/src/content/docs/reference/changelog.md`. The guides in `site/` say only when they were last checked. Change that date after you compare their facts with the new version.
4. Build the zip from a clean folder, so no old files slip in:

   ```
   npm ci
   npm run build
   composer install --no-dev
   npm run plugin-zip
   ```

5. Run `npm run plugin-check`. It unzips `datelark.zip` on the tests site and runs Plugin Check on it, the same check wordpress.org reviewers use. It must say "No errors found".
6. Merge the pull request once every GitHub check is green.

## 2. GitHub release

1. On `main`, tag the merge: `git tag v1.0.0` and `git push origin v1.0.0`.
2. On GitHub, open **Releases > Draft a new release**, pick the tag, paste the changelog entry and attach `datelark.zip`.

Sites install it with **Plugins > Add New Plugin > Upload Plugin**. Once Datelark is on WordPress.org, those sites get updates from there, because the folder and file name are the same.

## 3. WordPress.org (after approval)

WordPress.org hosts plugins in Subversion (SVN). Your WordPress.org username and an SVN password (set under **Account & Security** on your WordPress.org profile) are needed for the commit.

On Windows, use either:

- **TortoiseSVN** (https://tortoisesvn.net/): adds SVN to the right-click menu in File Explorer. Tick "command line client tools" while installing, so the `svn` commands below also work.
- **The `svn` command** alone, from the same installer, or `winget install Slik.Subversion`.

### First time: check out

```
svn checkout https://plugins.svn.wordpress.org/datelark C:\svn\datelark
```

With TortoiseSVN: right-click in an empty folder, **SVN Checkout...**, paste the address.

### Each release

1. Update the checkout: `svn update C:\svn\datelark` (TortoiseSVN: right-click the folder, **SVN Update**).
2. Stage the files from the zip:

   ```
   node bin/svn-stage.js datelark.zip C:\svn\datelark
   ```

   It replaces `trunk/` with the zip's contents, copies them to `tags/<version>/`, and puts the icons, banners, screenshots and `blueprints/blueprint.json` from `.wordpress-org/` into `assets/`. It refuses to touch a tag that already exists. It only writes files; nothing is sent until you commit.

3. Tell SVN about new and removed files:

   ```
   cd C:\svn\datelark
   svn add --force trunk tags assets
   svn status
   ```

   Every line marked `!` is a file that was removed: run `svn rm` on it. With TortoiseSVN, use **SVN Commit...** instead: tick **Show unversioned files**, then select all; missing files are removed for you.

4. Look over `svn status` (or the commit window). Expect `A` for added and `M` for changed files in `trunk/`, `tags/<version>/` and `assets/`, and nothing else.
5. Commit:

   ```
   svn commit -m "Release 1.0.0" --username elevenmou
   ```

The store picks up the new version within a few minutes. It reads `Stable tag` from `trunk/readme.txt` and serves `tags/<that version>/`.

### Icons and banners

The store looks for these in `assets/` (copy them into `.wordpress-org/` first, so `svn-stage.js` finds them):

| File | Size |
| --- | --- |
| `icon-128x128.png`, `icon-256x256.png` | square icon |
| `banner-772x250.png`, `banner-1544x500.png` | header banner |

Without them, the store shows a generated icon and no banner.
