# Upgrade

## 1.11.2

Copying a testimonial into another locale (`action=copy_locale`) needs the permission "edit" in every target locale and "view" in the source locale. A role that may edit testimonials only in some locales can no longer copy into the others. Nothing to do if the roles grant view and edit in all locales.

`dest` may list several locales, comma separated (`dest=en,fr`); each gets its own copy. `dest` is required, without it the request gives 400; without `src` the locale of the request is copied, without `src` and `locale` the request gives 400. A URL without parent page (e.g. migrated from Sulu 2) or an empty URL is not copied: set the URL of a new locale before publishing it.

The webspace settings (`mainWebspace`) are no longer copied with a locale: the target locale keeps its own.

## 1.11.1

Patch release with a security fix. **Check the roles before you update:** the admin API of testimonials checks permissions now. Roles without testimonials permissions get 403 on testimonials after the update, also in places that worked before by accident.

### Upgrade steps

1. Before the update, go to Settings → User roles and open every role whose users work with testimonials. In the section "Testimonials" set the permissions of `sulu.testimonials.testimonials`:
   - view: see the list and the form of testimonials, their versions, and testimonials in a selection field of a page;
   - add, edit, delete: create, change and delete testimonials;
   - live: publish and unpublish testimonials and remove a draft. Without it saving works, publishing gives 403.

   The settings keep their own entry `sulu.testimonials.settings`.
2. `composer update manuxi/sulu-testimonials-bundle`, then clear the caches of admin and website (`bin/adminconsole cache:clear`, `bin/websiteconsole cache:clear`).
3. The project's `framework.default_locale` applies again. If the project relied on the bundle setting `en`, set `framework.default_locale: en` itself.
4. If `config/packages/sulu_testimonials.yaml` contains `use_star_widget`, delete the line. The option never had an effect and is deprecated; it still works, but triggers a deprecation notice.

| Request | Permission |
|---|---|
| `GET /admin/api/testimonials`, `GET …/{id}`, `GET …/{id}/versions` | view |
| `POST /admin/api/testimonials` | add |
| `PUT …/{id}`, `POST …/{id}?action=copy_locale` or `restore` | edit (`copy_locale` since 1.11.2 also edit in every target locale `dest` and view in the source locale `src`) |
| `DELETE …/{id}` | delete |
| `POST`/`PUT` with `action=publish`, `POST …/{id}?action=unpublish` or `remove_draft` | live (in addition) |
