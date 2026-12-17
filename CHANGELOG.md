# Changelog

Earlier versions are described in the [releases on GitHub](https://github.com/manuxi/SuluTestimonialsBundle/releases) and in the commit history.

## 1.11.0 (2026-12-17)

### Added

- Testimonials in the tile "Open drafts" of [manuxi/sulu-dashboard-bundle](https://github.com/manuxi/SuluDashboardBundle) (1.8 and later): testimonials that were never published, have unpublished changes or are in review appear in the table, "Testimonials" is a new entry of the type filter, and the pen button opens the testimonial form. The new `OpenTestimonialsProvider` implements the extension point `OpenItemsProviderInterface`, the query is `TestimonialRepository::findOpenItems()` (current version only, newest change first). Rights as in the testimonial admin (`sulu.testimonials.testimonials`, view). The dashboard stays optional: the service is only loaded when its interface is available (`dashboard-open-items.yaml`). See the README.

## 1.10.1 (2026-12-03)

### Fixed

- The sitemap builds every URL through the portal of its own language. Before, the URLs and alternates of a testimonial were glued to the host of the requested sitemap: with one domain per language the German and Dutch addresses ended up on the English domain and answered 404, and on a shared domain the locale prefix was missing. Languages without a portal in the webspace are left out.
- Language switcher and hreflang links of the testimonial page (`localizations`) list only languages in which the testimonial is published; the preview takes the drafts. Before, every language with a route appeared, also one that was saved but never published, and its link answered 404. `TestimonialsController::getLocalizationsArrayForEntity()` takes the stage as an optional second argument.
