# Admin-Listen-Anpassung

[← Zurück zur README](../README.de.md)

## Bewertungsanzeige in Admin-Listen

Standardmäßig wird die Bewertung als einfache Zahl in Admin-Listen angezeigt. Sterne, Veröffentlichungsstatus und Ghost-Sprache liefert das optionale [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle). Es ist keine Voraussetzung dieses Bundles.

## SuluAdminExtrasBundle verwenden (optional)

### Installation

```bash
composer require manuxi/sulu-admin-extras-bundle
```

Das JavaScript des AdminExtrasBundles wird wie in dessen README beschrieben in `assets/admin` eingebunden und gebaut. Das JavaScript dieses Bundles dann **nicht** zusätzlich importieren: beide melden das Feld `star_rating` an, und der Admin bricht nach dem Login mit „The key "star_rating" has already been used“ ab.

### Star Rating Transformer einstellen

`config/packages/sulu_admin_extras.yaml`:

```yaml
sulu_admin_extras:
    star_rating:
        show_value: true      # Zahl neben den Sternen anzeigen
        max_value: 10         # sollte zu sulu_testimonials.rating.max_value passen
```

### In der Listen-Konfiguration aktivieren

Das Bundle enthält auskommentierte Transformer-Hinweise in den Listen-XML-Dateien. Zum Aktivieren:

**Option 1: Im Projekt überschreiben**

Die Listen-XML ins Projekt kopieren und den Transformer einkommentieren:

```bash
mkdir -p config/lists
cp vendor/manuxi/sulu-testimonials-bundle/src/Resources/config/lists/testimonials.xml \
   config/lists/testimonials.xml
```

Dann `config/lists/testimonials.xml` bearbeiten:

```xml
<property name="rating" translation="sulu_testimonials.rating" visibility="yes" sortable="true">
    <field-name>rating</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>
    <transformer type="star_rating">
        <params>
            <param name="max_value" value="10"/>
            <param name="show_value" value="true"/>
        </params>
    </transformer>
</property>
```

**Option 2: Globale Konfiguration nutzen**

Wenn `max_value` mit der globalen Konfiguration des AdminExtrasBundles übereinstimmt, können die Parameter weggelassen werden:

```xml
<transformer type="star_rating"/>
```

## Ergebnis

Mit aktiviertem Star Rating Transformer:

![Sternebewertung in Liste](img/admin-list-stars.png)

| Ohne Transformer | Mit Transformer |
|------------------|-----------------|
| `7` | ★★★⯪☆ (7/10) |
| `5` | ★★⯪☆☆ (5/10) |
| `10` | ★★★★★ (10/10) |

## Weitere Listen-Anpassungen

### Publish State Indicator

Der Transformer `publish_state_indicator` des AdminExtrasBundles zeigt den Status als Punkt in einer eigenen Spalte. In `testimonials.xml` ist er an der Eigenschaft `publishedState` bereits vorbereitet (auskommentiert):

```xml
<property name="publishedState" translation="sulu_admin.publish_state_indicator" type="string" visibility="always">
    <field-name>workflowPlace</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>
    <transformer type="publish_state_indicator"/>
</property>
```

Farben und weitere Optionen: `sulu_admin_extras.publish_state_indicator` (siehe Doku des AdminExtrasBundles).

### Ghost Locale Indicator

Für mehrsprachige Setups zeigt `ghost_locale_indicator` in einer eigenen Spalte, ob ein Eintrag in der aktuellen Sprache fehlt:

```xml
<property name="ghostLocale" translation="sulu_admin_extras.ghost_locale" visibility="always">
    <field-name>ghostLocale</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>
    <transformer type="ghost_locale_indicator"/>
</property>
```

## Ohne SuluAdminExtrasBundle

Ohne das AdminExtrasBundle bleibt die Bewertung eine Zahl. Wer eine eigene Darstellung möchte, kann einen eigenen List Field Transformer schreiben und in Sulus `listFieldTransformerRegistry` anmelden.

## Bundle Listen-Dateien

Das Bundle enthält diese Listen-Konfigurationen:

| Datei | Zweck |
|-------|-------|
| `testimonials.xml` | Haupt-Admin-Liste (alle Status) |
| `testimonials_published.xml` | Nur veröffentlichte Testimonials (für Overlays/Auswahlen) |

Beide Dateien enthalten auskommentierte Hinweise für den Star Rating Transformer.
