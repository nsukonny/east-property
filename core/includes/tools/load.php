<?php

/**
 * Load all tool classes.
 *
 * Usage of the CSV import:
 *
 * wp tools import-properties --dry-run          # ничего не пишет
 * wp tools import-properties --limit=20         # сначала двадцать
 * wp tools import-properties --yes              # без вопроса
 * wp tools import-properties --status=draft     # по умолчанию publish
 * wp tools import-properties --create-developers
 * wp tools import-properties --file=/абсолютный/путь.csv
 *
 * Usage of the distress unit move (JSON from export-distress-units.php):
 *
 * wp tools import-distress-units --dry-run
 * wp tools import-distress-units --limit=3 --skip-media    # на стейдж без загрузки медиа
 * wp tools import-distress-units --author=daria
 * wp tools import-distress-units --redirects=/root/distress-301.map
 * wp tools import-distress-units --no-russian              # без русских версий
 *
 * Usage of the floor cleanup of unit titles and slugs (old URLs answer 301):
 *
 * wp tools strip-unit-floors --dry-run --report=/tmp/unit-floors-plan.csv
 * wp tools strip-unit-floors --limit=10
 * wp tools strip-unit-floors --yes --report=/tmp/unit-floors.csv
 *
 * Usage of the translation of units and projects flagged need_translate.
 * The provider is TRANSLATE_PROVIDER in the .env next to wp-config.php —
 * gemini (default, key GEMINI_API_KEY) or deepl (key DEEPL_API_KEY):
 *
 * wp tools translate-units --limit=10 --dry-run
 * wp tools translate-units --limit=10
 * wp tools translate-units --post-type=property --limit=10
 * wp tools translate-units --post-id=12345    # переводит без оглядки на флаг
 *
 * Usage of the translation of location descriptions per language:
 *
 * wp tools translate-locations --limit=10 --dry-run
 * wp tools translate-locations --language=ru --limit=10
 * wp tools translate-locations --term-id=141 --force
 *
 * Usage of opening a language added in Polylang (copies carry the source text
 * and are flagged need_translate for translate-units):
 *
 * wp tools clone-language --locale=de_DE --dry-run
 * wp tools clone-language --locale=de_DE --limit=50
 * wp tools clone-language --locale=de_DE --post-type=property --yes
 *
 * Usage of the seeding of GCC countries, cities and areas (data/locations-gcc.json):
 *
 * wp tools seed-locations --dry-run
 * wp tools seed-locations --countries=qatar
 */

require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-property-importer.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-distress-units-importer.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-translation-client.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-deepl-client.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-gemini-client.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-unit-translator.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-location-translator.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-language-cloner.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-language-installer.php';
require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-menu-cloner.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-cache-warmer.php';
	require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-unit-floor-cleaner.php';
	require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-location-seeder.php';
	require_once get_stylesheet_directory() . '/core/includes/tools/class-tool-cli.php';
	Tools\CLI::register();
}
