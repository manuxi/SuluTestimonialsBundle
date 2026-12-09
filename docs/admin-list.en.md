# Admin List Customization

[← Back to README](../README.md)

## Rating Display in Admin Lists

By default, the rating is displayed as a plain number in admin lists. Stars, the publish state and the ghost locale come from the optional [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle). It is not a requirement of this bundle.

## Using SuluAdminExtrasBundle (optional)

### Installation

```bash
composer require manuxi/sulu-admin-extras-bundle
```

Add and build the JavaScript of the AdminExtrasBundle in `assets/admin` as described in its README. Then do **not** import the JavaScript of this bundle as well: both register the field `star_rating`, and the admin stops after login with "The key "star_rating" has already been used".

### Configure the Star Rating Transformer

`config/packages/sulu_admin_extras.yaml`:

```yaml
sulu_admin_extras:
    star_rating:
        show_value: true      # show the number next to the stars
        max_value: 10         # should match sulu_testimonials.rating.max_value
```

### Enable in List Configuration

The bundle includes commented transformer hints in the list XML files. To enable:

**Option 1: Override in your project**

Copy the list XML to your project and uncomment the transformer:

```bash
mkdir -p config/lists
cp vendor/manuxi/sulu-testimonials-bundle/src/Resources/config/lists/testimonials.xml \
   config/lists/testimonials.xml
```

Then edit `config/lists/testimonials.xml`:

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

**Option 2: Use the global configuration**

If `max_value` matches the global configuration of the AdminExtrasBundle, you can omit the params:

```xml
<transformer type="star_rating"/>
```

## Result

With the star rating transformer enabled:

![Star Rating in List](img/admin-list-stars.png)

| Without Transformer | With Transformer |
|---------------------|------------------|
| `7` | ★★★⯪☆ (7/10) |
| `5` | ★★⯪☆☆ (5/10) |
| `10` | ★★★★★ (10/10) |

## Other List Enhancements

### Publish State Indicator

The transformer `publish_state_indicator` of the AdminExtrasBundle shows the state as a dot in a column of its own. In `testimonials.xml` it is already prepared at the property `publishedState` (commented out):

```xml
<property name="publishedState" translation="sulu_admin.publish_state_indicator" type="string" visibility="always">
    <field-name>workflowPlace</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>
    <transformer type="publish_state_indicator"/>
</property>
```

Colors and further options: `sulu_admin_extras.publish_state_indicator` (see the docs of the AdminExtrasBundle).

### Ghost Locale Indicator

For multi-language setups, `ghost_locale_indicator` shows in a column of its own whether an entry is missing in the current locale:

```xml
<property name="ghostLocale" translation="sulu_admin_extras.ghost_locale" visibility="always">
    <field-name>ghostLocale</field-name>
    <entity-name>dimensionContent</entity-name>
    <joins ref="dimensionContent"/>
    <transformer type="ghost_locale_indicator"/>
</property>
```

## Without SuluAdminExtrasBundle

Without the AdminExtrasBundle the rating stays a number. For a display of your own, write a list field transformer and register it in Sulu's `listFieldTransformerRegistry`.

## Bundle List Files

The bundle includes these list configurations:

| File | Purpose |
|------|---------|
| `testimonials.xml` | Main admin list (all states) |
| `testimonials_published.xml` | Published testimonials only (for overlays/selections) |

Both files include commented hints for the star rating transformer.
