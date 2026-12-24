# SuluTestimonialsBundle

![php workflow](https://github.com/manuxi/SuluTestimonialsBundle/actions/workflows/php.yml/badge.svg)
![symfony workflow](https://github.com/manuxi/SuluTestimonialsBundle/actions/workflows/symfony.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://github.com/manuxi/SuluTestimonialsBundle/blob/main/LICENSE)
![GitHub Tag](https://img.shields.io/github/v/tag/manuxi/SuluTestimonialsBundle)
![Supports Sulu 3.0 or later](https://img.shields.io/badge/Sulu->=3.0-0088cc?color=00b2df)

[English](README.md) | **Deutsch**

Ein Sulu CMS Bundle zur Verwaltung von Kundenbewertungen, Reviews und Zitaten mit konfigurierbaren Sternebewertungen.

![Admin Ansicht](docs/img/template.extended.en.png)

## ✨ Features

- **Testimonial-Verwaltung** - Erstellen, bearbeiten und veröffentlichen von Kundenbewertungen
- **Sternebewertungssystem** - Konfigurierbare 5- oder 10-Punkte-Skala mit Sternsymbolen
- **Kontakt-Integration** - Verknüpfung von Testimonials mit Sulu-Kontakten
- **Smart Content Provider** - Testimonials in jeder Sulu-Seite über Smart Content nutzen
- **Selection Content Types** - Einzel- und Mehrfachauswahl von Testimonials
- **Workflow-Unterstützung** - Entwurf/Veröffentlicht-Workflow mit Versionierung
- **Mehrsprachigkeit** - Vollständige Übersetzungsunterstützung
- **SEO & Sitemap** - Integrierte SEO- und Sitemap-Unterstützung
- **Suchintegration** - Admin- und Website-Suchindizes
- **Papierkorb** - Gelöschte Testimonials wiederherstellen
- **Aktivitätsprotokoll** - Alle Änderungen nachverfolgen

## Breaking change
- **uuid** - seit Version 1.5.0 (nicht kompatibel zu vorherigen Versionen)

## 📋 Voraussetzungen

- PHP 8.2+
- Sulu CMS 3.0+
- Symfony 6.4+ / 7.0+

## 👩🏻‍🏭 Installation

### Schritt 1: Installation via Composer

```bash
composer require manuxi/sulu-testimonials-bundle
```

### Schritt 2: Bundle registrieren

Falls Symfony Flex nicht verwendet wird, in `config/bundles.php` hinzufügen:

```php
return [
    // ...
    Manuxi\SuluTestimonialsBundle\SuluTestimonialsBundle::class => ['all' => true],
];
```

### Schritt 3: Routen konfigurieren

In `config/routes/sulu_admin.yaml` hinzufügen:

```yaml
SuluTestimonialsBundle:
    resource: '@SuluTestimonialsBundle/Resources/config/routes_admin.yaml'
```

### Schritt 4: Datenbank aktualisieren

```bash
# Änderungen anzeigen
php bin/console doctrine:schema:update --dump-sql

# Änderungen anwenden
php bin/console doctrine:schema:update --force
```

### Schritt 5: Admin-Assets bauen

```bash
cd assets/admin
npm install
npm run build
```

### Kompatibilität des Admin-JavaScripts

Das Bundle enthält JavaScript-Registrierungen für seine Testimonial-Feldtypen. Der Import von `sulu-testimonials-bundle` ist optional und für serverseitige Routen, Controller oder Templates nicht erforderlich.

Wenn [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle) installiert ist, dessen JavaScript-Registrierung für die Sternefelder verwenden und `sulu-testimonials-bundle` **nicht zusätzlich** importieren. Beide Bundles registrieren das Feld `star_rating` unter demselben Schlüssel. Ein doppelter Import lässt den Sulu Admin nach dem Login mit folgendem Fehler hängen:

```text
Error: The key "star_rating" has already been used for another field
```

### Schritt 6: Berechtigungen vergeben

1. Zu **Einstellungen → Benutzerrollen** im Sulu Admin gehen
2. Die entsprechende Rolle auswählen
3. Berechtigungen für **Testimonials** aktivieren
4. Speichern und neu laden

Die Admin-API prüft diese Rechte ebenfalls (seit 1.11.1): Eine Rolle ohne Testimonials-Recht bekommt 403, Veröffentlichen und Zurückziehen brauchen „Live“. Das Kopieren in eine andere Sprache braucht zusätzlich „Bearbeiten“ in jeder Zielsprache und „Anzeigen“ in der Quellsprache (seit 1.11.2). Siehe [UPGRADE.md](UPGRADE.md).

## 🧶 Konfiguration

`config/packages/sulu_testimonials.yaml` erstellen:

```yaml
sulu_testimonials:
    rating:
        max_value: 5            # 5 oder 10 Punkte-Skala
        default_value: 3        # Standard-Bewertung für neue Testimonials
        use_star_symbols: true  # Sterne im Admin-Dropdown anzeigen
```

Siehe [Konfigurationsdokumentation](docs/configuration.de.md) für alle Optionen.

## 🎣 Verwendung

### Smart Content

Testimonials in beliebigen Seitenvorlagen verwenden:

```xml
<property name="testimonials" type="smart_content">
    <meta>
        <title lang="en">Testimonials</title>
        <title lang="de">Testimonials</title>
    </meta>
    <params>
        <param name="provider" value="testimonials"/>
        <param name="max_per_page" value="5"/>
        <param name="page_parameter" value="page"/>
    </params>
</property>
```

### Selection Types

Einzelnes Testimonial:

```xml
<property name="featured_testimonial" type="single_testimonial_selection">
    <meta>
        <title lang="de">Ausgewähltes Testimonial</title>
    </meta>
</property>
```

Mehrere Testimonials:

```xml
<property name="testimonials" type="testimonial_selection">
    <meta>
        <title lang="de">Testimonials</title>
    </meta>
</property>
```

### Twig-Template

```twig
{% for testimonial in testimonials %}
    <div class="testimonial">
        <blockquote>{{ testimonial.text|raw }}</blockquote>
        
        {% if testimonial.contact %}
            <cite>{{ testimonial.contact.fullName }}</cite>
        {% endif %}
        
        {# Bewertungsanzeige - nutzt globale Variable #}
        {% if testimonial.rating >= 0 %}
            {% set maxRating = testimonials_rating_max_value %}
            <div class="rating">
                {{ testimonial.rating }}/{{ maxRating }}
            </div>
        {% endif %}
    </div>
{% endfor %}
```

## 📖 Dokumentation

- [Installation](docs/installation.de.md)
- [Konfiguration](docs/configuration.de.md)
- [Verwendung & Templates](docs/usage.de.md)
- [Bewertungssystem](docs/rating.de.md)
- [Suche](docs/search.de.md)
- [MCP-Tools](docs/mcp.de.md)
- [Admin-Listen-Anpassung](docs/admin-list.de.md)

## 🔌 Optionale Integrationen

### Sternebewertung in Admin-Listen

Falls [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle) installiert ist, kann die Sternebewertungsanzeige in Admin-Listen aktiviert werden. Siehe [Admin-Listen-Dokumentation](docs/admin-list.de.md).

### Dashboard-Kachel

Mit [SuluDashboardBundle](https://github.com/manuxi/SuluDashboardBundle) zeigt das Dashboard die Kachel **Bewertungen**: die Zahl der veröffentlichten Testimonials je Sterne (höchste Bewertung zuerst) und darunter die Zahl der unveröffentlichten, mit Link zur Testimonial-Liste. Die Kachel steht in der schmalen Spalte, folgt der Sprache der Toolbar und erscheint nur für Benutzer mit dem Recht „Ansehen“ für Testimonials. Ohne das Dashboard-Bundle wird nichts geladen und nichts verlangt (`composer suggest`).

Screenshot-Bedarf: Dashboard mit der Kachel „Bewertungen“ (`docs/img/dashboard-ratings.de.png`).

Ab Dashboard-Bundle 1.8 erscheinen auch die Testimonials, die nicht so live sind, wie sie bearbeitet wurden (nie veröffentlicht, unveröffentlichte Änderungen, zur Abnahme), in der Kachel **Offene Entwürfe**, neben Seiten und Artikeln. Der Typ-Filter der Kachel hat einen neuen Eintrag „Testimonials“, der Stift-Button öffnet das Testimonial-Formular. Berücksichtigt wird nur der Entwurf in der gewählten Sprache, jüngste Änderung zuerst, höchstens fünfzig Einträge. Die Einträge erscheinen mit dem Recht „Ansehen“ für Testimonials. Der Service wird nur geladen, wenn das installierte Dashboard-Bundle den Erweiterungspunkt hat.

## 👩‍🍳 Mitwirken

Beiträge sind willkommen! Issues und Pull Requests können gerne eingereicht werden.

## 📄 Lizenz

Dieses Bundle steht unter der [MIT-Lizenz](LICENSE).