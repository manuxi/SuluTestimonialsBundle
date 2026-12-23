# Changelog

Earlier versions are described in the [releases on GitHub](https://github.com/manuxi/SuluTestimonialsBundle/releases) and in the commit history.

## 1.11.2 (2026-12-24)

### Security

- Copying a testimonial into another locale (`POST /admin/api/testimonials/{id}?action=copy_locale&src=…&dest=…`) needs the permission "edit" in every target locale, as in the Sulu 2 version, and "view" in the source locale (an additional check, like `TemplateGroupPermissionChecker::checkSource` in Sulu 3.1). Before, only the locale of the request was checked, so a role with edit rights in one locale could overwrite the content of a locale it may not edit.

### Fixed

- `copy_locale`: as in the Sulu 2 version, `dest` is required and may list several locales, comma separated; every target locale gets its own copy. Before, a list such as `en,fr` was stored as one locale "en,fr", and a missing `dest` copied into an empty locale; now it gives 400 (Sulu's `MissingParameterException`). Without `src` the locale of the request is the source, as in the Sulu 2 version and as Sulu 3.1 does for pages and articles (Sulu 3.0.x does not fall back); without `src` and `locale` the request gives 400. The response contains the testimonial in the locale of the request, or in the source locale when the request has none.
- `copy_locale` no longer fails with 500 "Expected a route value for the mandatory property url" when the URL of the source locale has no parent page (e.g. testimonials migrated from Sulu 2) or is empty (old data). As in Sulu's own copy of a page or article locale the URL is copied, and the target locale gets its route below the parent page in that locale; a URL without parent page or an empty URL cannot be copied and is left out, as in Sulu's copy of a whole page. The target locale then keeps its own URL, a new locale is a draft that needs a URL before it can be published.
- `copy_locale` keeps the webspace of the target locale (`mainWebspace`) instead of taking over the webspace of the source locale, which may not have the target locale; as in Sulu's copy of an article locale.
- Links to testimonials (`sulu.link.provider`, alias `testimonial`) skip a testimonial without content in the requested locale, e.g. after it was unpublished there, instead of returning a link with empty title and URL.

## 1.11.1 (2026-12-22)

> **Check your roles before updating.** Roles without testimonials permissions get 403 on testimonials after the update, and publishing needs the permission "live". Before, the admin API of testimonials checked no permissions at all. Give every role that works with testimonials the permissions of `sulu.testimonials.testimonials` (see UPGRADE.md).

### Security

- The admin API of testimonials checks the permissions of the role now: `TestimonialsController` implements Sulu's `SecuredControllerInterface` again (as in the Sulu 2 version), with the context `sulu.testimonials.testimonials` of the testimonials admin (view, add, edit, delete) and the locale of the request. Before, any admin user could read, change and delete testimonials through the API, even when the role allowed nothing; the admin only hid the buttons. This also applies to the testimonial selection in pages and to the versions list.
- Publishing, unpublishing and removing a draft of a testimonial (`action=publish` when saving or creating, and the actions `unpublish`, `remove_draft`) need the permission "live", as in Sulu's own article API.

### Fixed

- Links to testimonials (`sulu.link.provider`, alias `testimonial`) count a live testimonial as published. Sulu 3 leaves `workflowPlace` empty on the live content, so every link was marked unpublished; a draft counts as published while a live version exists. Only a missing content (`ContentNotFoundException`) skips a link now; other errors are no longer swallowed.
- The bundle no longer overwrites `framework.default_locale` of the project with `en`. It only adds its translation path now, as prepended config, so the project's own `framework` config keeps winning.
- Admin list in a locale without content (e.g. a newly added one): testimonials appear as ghosts with title, rating and contact of the locale they exist in, instead of empty rows. The ghost join goes through the unlocalized dimension like Sulu's own lists, so testimonials migrated from Sulu 2 without a ghost locale work as well. A testimonial is marked as ghost only if it has no draft content in the requested locale. Rating and title columns added by a project list are filled too.

### Deprecated

- The option `sulu_testimonials.rating.use_star_widget`. There is no star widget, the option never had an effect. It is still accepted, but triggers a deprecation notice and will be removed in the next major version. The default configuration of the bundle no longer sets it.

### Documentation

- Admin list: stars, publish state and ghost locale come from the SuluAdminExtrasBundle (config `sulu_admin_extras`, translation `sulu_admin_extras.ghost_locale`), not from the SuluTweaksBundle; do not import the JavaScript of both bundles. README links updated.
- `composer.json`: support links, the AdminExtrasBundle under `suggest`.

## 1.11.0 (2026-12-17)

### Added

- Testimonials in the tile "Open drafts" of [manuxi/sulu-dashboard-bundle](https://github.com/manuxi/SuluDashboardBundle) (1.8 and later): testimonials that were never published, have unpublished changes or are in review appear in the table, "Testimonials" is a new entry of the type filter, and the pen button opens the testimonial form. The new `OpenTestimonialsProvider` implements the extension point `OpenItemsProviderInterface`, the query is `TestimonialRepository::findOpenItems()` (current version only, newest change first). Rights as in the testimonial admin (`sulu.testimonials.testimonials`, view). The dashboard stays optional: the service is only loaded when its interface is available (`dashboard-open-items.yaml`). See the README.

## 1.10.1 (2026-12-03)

### Fixed

- The sitemap builds every URL through the portal of its own language. Before, the URLs and alternates of a testimonial were glued to the host of the requested sitemap: with one domain per language the German and Dutch addresses ended up on the English domain and answered 404, and on a shared domain the locale prefix was missing. Languages without a portal in the webspace are left out.
- Language switcher and hreflang links of the testimonial page (`localizations`) list only languages in which the testimonial is published; the preview takes the drafts. Before, every language with a route appeared, also one that was saved but never published, and its link answered 404. `TestimonialsController::getLocalizationsArrayForEntity()` takes the stage as an optional second argument.
