# Verwendung & Templates

[← Zurück zur README](../README.de.md)

## Content Types

### Smart Content

Die flexibelste Methode zur Anzeige von Testimonials. Unterstützt Filterung, Sortierung und Paginierung.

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

**Verfügbare Sortieroptionen:**
- `title` - Alphabetisch nach Titel
- `rating` - Nach Bewertungswert
- `authored` - Nach Erstellungsdatum
- `created` - Nach Anlagedatum
- `changed` - Nach letzter Änderung

**Filtern auf der Website:** Der Provider wertet auch Kategorien und Tags aus, die ein Besucher wählt. Er liest sie aus der Query-String, ein Filter ist also ein einfacher Link oder ein `GET`-Formular:

| Parameter | Bedeutung | Beispiel |
|---|---|---|
| `categories` | Kategorie-IDs, kommagetrennt | `?categories=9,12` |
| `tags` | Tag-Namen, kommagetrennt | `?tags=Support,Online` |

Mehrere Werte werden standardmäßig mit **ODER** verknüpft; mit `website_categories_operator` / `website_tags_operator` auf `AND` in den Params des Felds müssen alle zutreffen. Die Auswahl des Besuchers schränkt das Ergebnis des Felds weiter ein, im Admin gesetzte Kategorien und Tags gelten weiterhin. Paginierung und die Gesamtzahl der Smart-Content-Ansicht (`view.total`) beziehen sich auf das gefilterte Ergebnis. Die Parameternamen lassen sich mit `categories_parameter` und `tags_parameter` ändern.

### Einzelauswahl

Ein bestimmtes Testimonial auswählen:

```xml
<property name="featured_testimonial" type="single_testimonial_selection">
    <meta>
        <title lang="de">Ausgewähltes Testimonial</title>
    </meta>
</property>
```

### Mehrfachauswahl

Mehrere Testimonials auswählen:

```xml
<property name="testimonials" type="testimonial_selection">
    <meta>
        <title lang="de">Ausgewählte Testimonials</title>
    </meta>
</property>
```

## Twig-Funktionen

### `sulu_resolve_testimonial`

Ein einzelnes Testimonial per ID auflösen:

```twig
{% set testimonial = sulu_resolve_testimonial(42, app.request.locale) %}
{% if testimonial %}
    <h3>{{ testimonial.title }}</h3>
{% endif %}
```

### `sulu_get_testimonials`

Eine Liste von Testimonials abrufen:

```twig
{% set testimonials = sulu_get_testimonials(10, app.request.locale) %}
{% for testimonial in testimonials %}
    <div>{{ testimonial.title }}</div>
{% endfor %}
```

## Template-Beispiele

### Einfache Testimonial-Liste

```twig
{% for testimonial in testimonials %}
    <article class="testimonial">
        <blockquote>
            {{ testimonial.text|raw }}
        </blockquote>
        
        {% if testimonial.contact %}
            <footer>
                <cite>{{ testimonial.contact.fullName }}</cite>
            </footer>
        {% endif %}
    </article>
{% endfor %}
```

### Mit Bewertungsanzeige

```twig
{% for testimonial in testimonials %}
    <article class="testimonial">
        {{ testimonial.text|raw }}
        
        {% if testimonial.rating is defined and testimonial.rating >= 0 %}
            {% set maxRating = testimonials_rating_max_value %}
            {% set starValue = testimonial.rating %}
            
            {# 10-Punkte in 5-Sterne-Anzeige umrechnen #}
            {% if maxRating == 10 %}
                {% set starValue = testimonial.rating / 2 %}
            {% endif %}
            
            <div class="rating" aria-label="Bewertung: {{ testimonial.rating }}/{{ maxRating }}">
                {% for i in 1..5 %}
                    {% if starValue >= i %}
                        <span class="star filled">★</span>
                    {% elseif starValue >= i - 0.5 %}
                        <span class="star half">⯪</span>
                    {% else %}
                        <span class="star empty">☆</span>
                    {% endif %}
                {% endfor %}
                <span class="rating-text">({{ testimonial.rating }}/{{ maxRating }})</span>
            </div>
        {% endif %}
    </article>
{% endfor %}
```

### Vollständiges Template

```twig
{% for testimonial in testimonials %}
    <article class="testimonial card">
        {# Bild #}
        {% if testimonial.image %}
            {% set media = sulu_resolve_media(testimonial.image, app.request.locale) %}
            {% if media %}
                <img src="{{ media.thumbnails['sulu-240x'] }}" 
                     alt="{{ testimonial.title }}"
                     class="testimonial-image">
            {% endif %}
        {% endif %}
        
        <div class="testimonial-content">
            {# Titel #}
            <h3>{{ testimonial.title }}</h3>
            
            {# Zitat-Text #}
            <blockquote>
                {{ testimonial.text|raw }}
            </blockquote>
            
            {# Autor-Info #}
            {% if testimonial.showContact|default and testimonial.contact %}
                <div class="author">
                    <strong>{{ testimonial.contact.fullName }}</strong>
                    
                    {# Organisation #}
                    {% if testimonial.showOrganisation|default %}
                        {% if testimonial.contact.accountContacts|length > 0 %}
                            <span class="organisation">
                                {{ testimonial.contact.accountContacts[0].account.name }}
                            </span>
                        {% endif %}
                    {% endif %}
                </div>
            {% endif %}
            
            {# Datum #}
            {% if testimonial.showDate|default and testimonial.date %}
                <time datetime="{{ testimonial.date|date('Y-m-d') }}">
                    {{ testimonial.date|format_datetime('medium', 'none', locale=app.request.locale) }}
                </time>
            {% endif %}
            
            {# Bewertung #}
            {% if testimonial.rating >= 0 %}
                {% set maxRating = testimonials_rating_max_value %}
                <div class="rating">
                    {{ testimonial.rating }}/{{ maxRating }} Sterne
                </div>
            {% endif %}
            
            {# Quelle #}
            {% if testimonial.source %}
                <div class="source">
                    {% if testimonial.website %}
                        <a href="{{ testimonial.website }}" target="_blank" rel="noopener">
                            {{ testimonial.source }}
                        </a>
                    {% else %}
                        {{ testimonial.source }}
                    {% endif %}
                </div>
            {% endif %}
        </div>
    </article>
{% endfor %}
```

## Verfügbare Properties

| Property | Typ | Beschreibung |
|----------|-----|--------------|
| `title` | string | Testimonial-Titel |
| `text` | string | Haupt-Testimonial-Text (HTML) |
| `rating` | int | Bewertungswert (0 bis max_value) |
| `source` | string | Quelle des Testimonials |
| `website` | string | URL zur Originalquelle |
| `date` | DateTime | Testimonial-Datum |
| `showDate` | bool | Ob das Datum angezeigt werden soll |
| `showContact` | bool | Ob Kontaktinfos angezeigt werden sollen |
| `showOrganisation` | bool | Ob die Organisation angezeigt werden soll |
| `contact` | Contact | Verknüpfter Sulu-Kontakt |
| `image` | Media | Testimonial-Bild |

## Sitemap und Sprachversionen (hreflang)

Das Bundle ergänzt die Sitemap `testimonials`. Sie enthält jedes Testimonial, das in der Sprache des abgefragten Hosts veröffentlicht ist, außer im Reiter SEO ist „In Sitemap ausblenden“ gesetzt.

Die Adresse jeder Sprache kommt aus der Portal-Konfiguration des Webspaces, nie vom Host der abgefragten Sitemap. Läuft jede Sprache auf einer eigenen Domain (etwa de auf `example.de`, en auf `example.com`), zeigt die deutsche Fassung eines Testimonials auch beim Aufbau der Sitemap von `example.com` auf `example.de`. Sulus Standard-Template der Sitemap gibt nur Alternates der eigenen Domain aus, ein Eintrag nennt in diesem Aufbau also nur seine eigene Sprache. Sprachen ohne Portal im Webspace fallen weg.

Die Testimonial-Seite übergibt dem Template die Variable `localizations` (Sprachumschalter und hreflang-Links im Seitenkopf). Sie enthält nur Sprachen, in denen das Testimonial veröffentlicht ist, in der Vorschau die Entwürfe.

## Templates überschreiben

Eigenes Template erstellen durch Kopieren des Bundle-Templates:

```bash
# Bundle-Template ins Projekt kopieren
cp vendor/manuxi/sulu-testimonials-bundle/src/Resources/views/testimonial.html.twig \
   templates/testimonials/testimonial.html.twig
```

Dann nach Bedarf anpassen. Das Bundle verwendet automatisch das eigene Template, wenn es in den Standard-Symfony-Template-Verzeichnissen existiert.
