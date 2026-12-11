# Changelog

Earlier versions are described in the [releases on GitHub](https://github.com/manuxi/SuluTestimonialsBundle/releases) and in the commit history.

## Unreleased

### Documentation

- Admin list: stars, publish state and ghost locale come from the SuluAdminExtrasBundle (config `sulu_admin_extras`, translation `sulu_admin_extras.ghost_locale`), not from the SuluTweaksBundle; do not import the JavaScript of both bundles. README links updated.
- `composer.json`: support links, the AdminExtrasBundle under `suggest`.

### Fixed

- Admin list in a locale without content (e.g. a newly added one): testimonials appear as ghosts with title, rating and contact of the locale they exist in, instead of empty rows. The ghost join goes through the unlocalized dimension like Sulu's own lists, so testimonials migrated from Sulu 2 without a ghost locale work as well. A testimonial is marked as ghost only if it has no draft content in the requested locale. Rating and title columns added by a project list are filled too.
- The sitemap builds every URL through the portal of its own language. Before, the URLs and alternates of a testimonial were glued to the host of the requested sitemap: with one domain per language the German and Dutch addresses ended up on the English domain and answered 404, and on a shared domain the locale prefix was missing. Languages without a portal in the webspace are left out.
- Language switcher and hreflang links of the testimonial page (`localizations`) list only languages in which the testimonial is published; the preview takes the drafts. Before, every language with a route appeared, also one that was saved but never published, and its link answered 404. `TestimonialsController::getLocalizationsArrayForEntity()` takes the stage as an optional second argument.
