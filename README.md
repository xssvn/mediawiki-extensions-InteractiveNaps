# InteractiveNaps

**InteractiveNaps** is an extension for MediaWiki that provides [Fandom-style interactive maps](https://community.fandom.com/wiki/Help:Interactive_Maps) alongside its visual editor.

This is a fork of [DataMaps](https://www.mediawiki.org/wiki/Extension:DataMaps) by alex4401. It uses Fandom's map format in place of the DataMaps one, and adds Parsoid support.

Requires MediaWiki 1.47 or later.

## Installation

### Using [phuo](https://github.com/t7ru/phuo)

```sh
phuo add github:xssvn/InteractiveNaps
```

### Traditional

```sh
git clone https://github.com/xssvn/mediawiki-extensions-InteractiveNaps.git extensions/InteractiveNaps
```

In `LocalSettings.php`:

```php
wfLoadExtension( 'InteractiveNaps' );
```

## Configuration

Upstream's [options](https://www.mediawiki.org/wiki/Extension:DataMaps) still apply with the `$wgInteractiveNaps` prefix, except these, which were removed:

- `PublicSchemaPath`
- `EnableVisualEditor`
- `EnableOnWikiFeatureFlags`
- `EnableCreateMap`
- `EnableFandomPortingTools`
- `AllowExperimentalFeatures`

## License

[GPL-2.0-or-later](./LICENSE.md). The vendored Leaflet is a [modified build](https://github.com/alex4401/Leaflet).
