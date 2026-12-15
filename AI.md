# Implement WP Builder

You are implementing a WordPress theme or plugin that consumes `juniorenato/wp-builder`. Register the features below with the public PHP API. Leave this package unchanged: do not edit `lib/`, `views/`, `assets/`, or `lang/`, and do not copy those directories into the theme or plugin.

This library is a fluent API for developers. It does not add a graphical builder. Use the classes and methods in this file. When a signature or edge case is not here, read `README.md` and the matching class under `lib/`. Do not invent methods, hooks, `block.json` files, or a JavaScript build for blocks.

## Requirements

- PHP 8.4 or later.
- WordPress. Server-rendered blocks need WordPress 7.0 or later (`supports.autoRegister`). On older WordPress, `Block::register()` returns `false` and the rest of the library still runs.
- Namespace `WPB\`. Autoload is PSR-4 from `lib/`.

## Where the consuming code lives

Put registrations in the theme or plugin, not in this package.

```text
functions.php                         Builder, then each registration
inc/                                  optional split of those registrations
assets/public/blocks/{block-file}.css default block CSS directory
assets/public/blocks/{block-file}.js  default block JS directory
template-parts/blocks/{block-file}.php
template-parts/blocks/core-{slug}.php
```

`{block-file}` is the block name with `/` replaced by `-`: `my-theme/cta` becomes `my-theme-cta`.

Two directories are configurable. Both are relative to the child theme, then the parent. Pass no argument to read the directory in effect. Set them before `register()`. An empty path, a drive letter, or a path that contains `..` is ignored and reported in the admin. Do not add a leading slash.

```php
use WPB\Builder;

Builder::blockAssets('assets/dist/blocks');
Builder::blockTemplates('parts/blocks');

Builder::blockAssets();
Builder::blockTemplates();
```

`blockAssets()` is the directory `Block::assets()` reads. The default is `assets/public/blocks`. `my-theme/team` then loads `my-theme-team.css` and `my-theme-team.js` from that directory. Calling `blockAssets()` does not enqueue anything. The block still has to call `assets()`.

`blockTemplates()` is the directory for the convention template and for core block overrides. The default is `template-parts/blocks`. With no `template()` call, `my-theme/team` loads `template-parts/blocks/my-theme-team.php`. After `blockTemplates('parts/blocks')`, that file is `parts/blocks/my-theme-team.php`, and `core/paragraph` is `parts/blocks/core-paragraph.php`.

`template('parts/blocks/hero')` is a different call. That slug is the full path. `blockTemplates()` does not prefix it. Use `template()` for one block. Use `blockTemplates()` for the convention shared by every block and by core overrides.

## Bootstrap

Load Composer's autoloader before `wp-settings.php`, or from the theme or plugin. Construct `Builder` from the theme or plugin, once.

```php
use WPB\Builder;

new Builder(Builder::THEME, 'my-theme');
```

A plugin uses `Builder::PLUGIN`. The second argument is the project text domain. Omit it and every caller string stays as written.

The library does not load that domain. The theme or plugin still calls `load_theme_textdomain()` or `load_plugin_textdomain()`. Pass the source string in labels. The library calls `__($text, $domain)` when the label is registered or rendered, and only after `init` has started.

These caller strings use that domain:

- Post type and taxonomy singular name, plural name, and every `labels()` value.
- Meta box title.
- Menu location description.
- Field label and description on a post type, taxonomy, menu, meta box, admin page, customizer, and block.
- Customizer panel title, section title, and their descriptions.
- Block title and description.

Glue words in generated post type and taxonomy labels (`add`, `edit`, `view`, `search`, `new`, `found`, and the feminine forms) use the package domain `wpb`. So do repeater buttons and the media modal. The package loads `lang/wpb-{locale}.mo` (`en_US` and `pt_BR`) and does not copy that file into `wp-content/languages`.

These strings are not passed through the project domain. Translate them at the call site with `__('Hardcover', 'my-theme')` after the project domain is loaded:

- Select, radio, and checkbox choice labels.
- Block enum and radio choice text.
- Admin page title and menu title.
- Block keywords.

`Builder::translate($text)` runs that lookup. It returns `$text` when no domain was set, the string is empty, or `init` has not started. `Builder::textDomain()` returns the domain, or `null`. `Builder::canLoadTranslations()` is true once `init` has started.

`Builder::isTheme()` and `Builder::isPlugin()` read the environment from the constructor.

`Builder::onInit($callback, $priority = Builder::INIT_REGISTER)` runs `$callback` on `init`. A call made while that priority is still ahead stays scheduled. A priority that already ran, and any call after `init`, runs immediately. `INIT_TEXT_DOMAIN` and `INIT_POST_TYPE` are `-1`. `INIT_REGISTER` is `10`. Post type edits use `INIT_POST_TYPE`. New types, taxonomies, menus, blocks, and meta boxes use `INIT_REGISTER`.

`Builder::url($absolutePath)` returns a public URL for a path inside this install, or an empty string when the path is outside it. `Builder::PATH` points at packaged views and translations: `FORM` (`views/form/`), `LANG` (`lang/`), `PAGE` (`views/`), and `BLOCK` (`views/blocks/`). `PATH['BLOCK']` is the library repeater view, not the theme block directory.

Constructors are safe to call from a bootstrap file. A registration made during `init` still runs inside that hook. A registration made after `init` has finished waits until the next request.

## Failures

Invalid fluent registration is reported with `WPB\Notices` and the request keeps running. `Notices::error()` queues a message once. `render()` prints it in the admin, as an error, to users who can `manage_options`.

`Header` and `Csp` throw `InvalidArgumentException` when a name or a value cannot be sent.

## Choose the class

| Need | Class | Then read the value with |
| --- | --- | --- |
| New post type | `WPB\PostTypes\CustomPostType` | `get_post_meta()` for fields |
| Change `post`, `page`, or another registered type | `WPB\PostTypes\EditPostType` | — |
| Hide a type from menus, search, and public queries | `WPB\PostTypes\RemovePostType` | — |
| Taxonomy | `WPB\Taxonomies\Taxonomy` | `get_term_meta()` for fields |
| Menu location and item fields | `WPB\Menus\Menu` | `$item->field` or `get_post_meta($item->ID, 'field', true)` |
| Appearance → Customize | `WPB\Customizer\Customizer` | `Customizer::get('field')` |
| Meta box on a post screen | `WPB\MetaBoxes\MetaBox` | `get_post_meta()` |
| Admin menu and settings | `WPB\Pages\AdminPage` | `get_option('field')` |
| Server-rendered block | `WPB\Blocks\Block` | render callback, theme template, or post meta |
| Disable comments | `WPB\Comments\Comment` | — |
| Front-end cleanup or page cache | `WPB\Performance\Performance` or `PageCache` | — |
| XML-RPC, user enumeration, file editor | `WPB\Security\Security` | — |
| Response headers | `WPB\Http\Header` | — |
| Content-Security-Policy | `WPB\Http\Csp` | — |
| Login, comment, REST, or form limits | `WPB\Security\RateLimit` | — |

Declare every field before `register()`. Field names use only letters, numbers, hyphens, and underscores, and names at one level are unique.

Admin form helpers on a post type, taxonomy, menu, meta box, and admin page return void. Call them as separate statements. Customizer section fields and block attributes return the object and can be chained. `Taxonomy::setLabels()` and `MetaBox::metaBoxId()` return void.

## Custom post types

Quick form: `new CustomPostType('book', 'book', 'books')`. The fourth argument is masculine labels (`true` by default). Pass `false` for feminine labels.

Fluent form. Default supports are `title` and `editor`. `args()` accepts any `register_post_type()` argument. `register()` sends the type on `init`.

```php
use WPB\PostTypes\CustomPostType;

$books = new CustomPostType();
$books->setPostType('book')
    ->setLabels('book', 'books')
    ->icon('dashicons-book')
    ->position('20')
    ->supports('thumbnail', true)
    ->supports('excerpt', true)
    ->taxonomies(['genre'])
    ->rewrite('slug', 'books')
    ->args([
        'public'       => true,
        'has_archive'  => true,
        'show_in_rest' => true,
    ]);
$books->addTextField('isbn', 'ISBN', 'International Standard Book Number');
$books->register();
```

`register($postType, $singular, $plural, $male)` can set the key and labels and then queue registration. It returns `false` when the key or either label is missing.

Built-in defaults, before `args()` overrides them: `public`, `show_in_rest`, supports `title` and `editor`, `menu_position` `5`, `capability_type` `post`, `hierarchical` false, `has_archive` false. `description` is read from the option `_{postType}_description`. `query_var` is the sanitized plural label.

`labels($key, $value)` sets one label. `labels(['menu_name' => 'Library'])` sets several. `$ucfirst` defaults to true. Pass `false` to keep the source capitalization. Singular and plural still come from `setLabels()`.

`supports('thumbnail', true)` adds one feature. `supports(['excerpt' => true, 'author' => true], true)` adds a map. The second argument must be truthy for the map form. Further calls merge. Known features include `title`, `editor`, `author`, `thumbnail`, `excerpt`, `trackbacks`, `custom-fields`, `comments`, `revisions`, `page-attributes`, and `post-formats`.

`taxonomies('genre')` or `taxonomies(['genre', 'writer'])` appends. Further calls append again.

`rewrite('slug', 'books')` sets one key and turns `with_front` on. `rewrite(['slug' => 'books', 'feeds' => false])` sets a map. `rewrite(true)` fills slug, `with_front`, `pages`, and `feeds`. Accepted keys: `slug`, `with_front`, `feeds`, `pages`, `ep_mask`.

`icon()` sets `menu_icon` to a Dashicon class or an image URL. `position()` sets `menu_position`. `args($key, $value)` or `args([...])` accepts any `register_post_type()` argument and overrides the same key set earlier.

Fields added on the post type are post meta in a meta box. For an explicit title, context, or priority, build a `MetaBox` and pass one box or a list to `metaBox()`.

Edit an existing type. This merges arguments. It does not replace the whole registration. `setPostType()` copies the arguments already stored on that type. Fields and `metaBox()` on this object are registered when `edit()` runs.

```php
use WPB\PostTypes\EditPostType;

new EditPostType('post', [
    'has_archive' => true,
    'menu_icon'   => 'dashicons-welcome-write-blog',
]);
```

Or `setPostType()`, `args()`, then `edit()`. `edit($postType, $args)` does both. Add fields before `edit()`:

```php
$pages = new EditPostType();
$pages->setPostType('page');
$pages->addTextField('kicker', 'Kicker');
$pages->edit();
```

`new RemovePostType('attachment')` hides the type. It does not unregister it. `remove($postType)` does the same on an existing instance. The type stays registered with `public`, `show_ui`, search, nav menus, and the admin bar turned off.

## Taxonomies

Quick form: `new Taxonomy('genre', 'book', 'genre', 'genres')`. The second argument is one post type slug or a list.

```php
use WPB\Taxonomies\Taxonomy;

$genre = new Taxonomy();
$genre->taxonomy('genre');
$genre->postTypes(['book']);
$genre->setLabels('genre', 'genres');
$genre->rewrite('slug', 'genres');
$genre->args([
    'hierarchical'      => true,
    'show_admin_column' => true,
    'show_in_rest'      => true,
]);
$genre->addTextField('accent_color', 'Accent color');
$genre->register();
```

`setLabels()` returns void. `taxonomy()`, `postTypes()`, `rewrite()`, and `args()` return the taxonomy.

`postTypes('book')` accepts one slug. An array appends. Further calls append again. Pass every slug in one call or across calls.

`register($taxonomy, $postType, $singular, $plural, $male)` sets those values and queues registration. It returns `false` when any of the four values is missing.

`labels($key, $value)` sets one label. A map still needs the second argument: `labels(['name' => 'Genres'], '')`. `$ucfirst` defaults to true.

`rewrite('slug', 'genres')` sets one key and turns `with_front` on. `rewrite([...])` sets a map. `rewrite(true)` fills the slug from the singular label and turns `with_front` on. Accepted keys: `slug`, `with_front`, `hierarchical`, `ep_mask`.

`capabilities($key, $value)` or `capabilities([...])` sets taxonomy capabilities.

`args($key, $value)` or `args([...])` accepts any `register_taxonomy()` argument.

Term fields are term meta on the add and edit screens.

## Menus

Quick form: `new Menu('primary', 'Primary menu')`. The slug passes through `sanitize_key()`.

```php
use WPB\Menus\Menu;

$primary = new Menu();
$primary->location('primary', 'Primary menu');
$primary->location('footer', 'Footer menu');
$primary->addTextField('icon', 'Icon', 'Dashicon class or a short label.');
$primary->register();
```

`location()` returns the menu. `addTextField()` returns void, so it cannot sit in that chain.

Print the menu with `wp_nav_menu()`. Read the assignment with `get_nav_menu_locations()`.

Item fields are post meta on the menu item. `wp_setup_nav_menu_item` copies each value onto `$item`. A `Menu` with locations shows those fields only while the menu assigned to one of those locations is edited. A `Menu` with fields and no locations shows them on every menu.

Registering the same field name again does not create a second field. The first label, type, and choices stay, and that menu's locations may edit the same value.

A name WordPress already uses on the item (`url`, `title`, `classes`, and the same kind of key) is ignored and reported in the admin. The menu editor and the Customizer save the same fields. A repeater stays on the menu screen. Rich text is a visual editor there and a textarea in the Customizer.

## Customizer

One `Customizer` can hold several sections. A section id and each field name pass through `sanitize_key()`. `register()` hooks `customize_register`. A section id that already exists is left in place and the fields are added to it. Site Identity is not changed.

In a theme, values are theme mods. In a plugin, they are options. `storage('theme_mod')` or `storage('option')` overrides that for the whole customizer. `saveAsOption()` stores one section as options.

`Customizer::get($id, $default = null)` returns the raw value. Escape it in the template. An image or file is an attachment ID. A checkbox is a boolean. A color is hex. Select and radio keep only a choice key. `addHtmlField()` stores HTML allowed in post content; print it with `wp_kses_post()`.

```php
use WPB\Customizer\Customizer;

$theme = new Customizer();
$theme->panel('site', 'Site')->description('General options.')->priority(20);
$theme->section('contact', 'Contact')
    ->description('Details shown in the footer.')
    ->panel('site')
    ->addTextField('phone', 'Phone', 'Include the area code.')
    ->addImageField('logo', 'Logo');
$theme->register();
```

```php
echo esc_html(Customizer::get('phone'));
echo wp_get_attachment_image((int) Customizer::get('logo'));
```

Section fields, with the default after the description:

- `addTextField`, `addTextareaField`, `addHtmlField`, `addColorField`: string default `''`
- `addNumberField`: `int|float` default `0`
- `addCheckboxField`: `bool` default `false`
- `addSelectField($name, $label, $options, $description = '', $default = '')`
- `addRadioField($name, $label, $options, $description = '', $default = '')`
- `addImageField`, `addFileField`: attachment ID default `0`

These signatures differ from admin form fields. Do not pass `$class`, `$attrs`, or `multiple` here.

A section repeater is one setting. The saved value is a list. `end()` returns the section. Subfields use the section scalar methods and can be chained. `addRichTextField()` is rejected inside a repeater; use a textarea or an HTML field. Nested repeaters use the same call. `preview($selector, $callback)` on the root repeater marks the element the preview refreshes.

```php
$theme->section('contact', 'Contact')
    ->repeater('hours', 'Hours')
        ->addTextField('day', 'Day')
        ->addTextField('time', 'Time')
        ->end();
```

`priority($int)` on a panel or a section sets its order. `register()` returns `false` when the instance declared nothing.

`preview('.hours', $callback)` on the root repeater refreshes that element. The callback must render the element matched by the selector. An empty selector or a callback that is not callable is reported when the customizer registers, and the preview reloads the whole frame. Nested repeaters ignore `preview()`.

An empty id, an empty label, a duplicated setting, or a choice default outside its options is ignored and reported with `Notices`. Choice labels are not translated by the library.

## Meta boxes

Use `MetaBox` when the box needs its own title, screen, context, or priority. Attach it with `CustomPostType::metaBox()`, or register it alone.

```php
use WPB\MetaBoxes\MetaBox;

$seo = new MetaBox();
$seo->metaBoxId('page_seo');
$seo->title('SEO')
    ->screen('page')
    ->context('normal');
$seo->addTextField('meta_title', 'Meta title');
$seo->register();
```

`metaBoxId()` returns void. `title()`, `screen()`, `context()`, and `priority()` return the meta box. `addTextField()` returns void.

`context()` is `normal` (the default), `side`, or `advanced`. `priority()` is `high`, `core`, `default` (the default), or `low`. Call `screen()` once per screen. `args($map)` merges callback arguments passed to the box. `register()` returns `false` unless the box id, the title, and at least one screen are set. `register($title, $screen)` sets the title and the screen only when both arguments are present. Call `metaBoxId()` before that. Values are post meta. The title is translated with the project text domain.

## Admin pages

With no render callback, the page is a Settings API form and each field is registered with `register_setting()`. Values are options: `get_option('company_name')`.

```php
use WPB\Pages\AdminPage;

$settings = new AdminPage();
$settings->title('Theme settings')
    ->icon('dashicons-admin-generic')
    ->position('59');
$settings->addTextField('company_name', 'Company name', 'Shown in the footer.');
$settings->register();
```

`parent('themes')` places it under Appearance. `parent()` and `parentSlug()` append `.php` when it is missing. A submenu still needs a title. The constructor accepts the parent as the third argument: `new AdminPage('Reports', $callback, 'tools')`.

`title()` sets the page title, the menu title, and the slug from one string. Set them apart when they differ:

```php
$settings->pageTitle('Theme settings');
$settings->menuTitle('Theme');
$settings->slug('theme-settings');
```

`slug()` and `menuSlug()` run the slug through `sanitize_title()`. `capability()` defaults to `manage_options`. `icon()` and `iconUrl()` default to `dashicons-laptop`. `position()` defaults to `2`. `callback($callable)` replaces the settings form. `register($title, $callback, $parent)` sets any of those and queues the page. It returns `false` when the page title, menu title, or slug is missing.

Page titles are not translated by the library. Pass an already translated string when the project domain is loaded.

## Admin form fields

`CustomPostType`, `Taxonomy`, `Menu`, `MetaBox`, and `AdminPage` share these methods. Customizer sections do not.

| Method | Stored value |
| --- | --- |
| `addTextField($name, $label, $description = '', $class = '', $attrs = [])` | text |
| `addTextareaField(...)` | textarea |
| `addHtmlField(...)` | HTML allowed in post content |
| `addNumberField(...)` | number |
| `addColorField($name, $label, $description = '', $class = '', $attrs = [])` | hex color |
| `addSelectField($name, $label, $options, $multiple = false, ...)` | one choice, or a list |
| `addRadioField($name, $label, $options, ...)` | one choice |
| `addCheckboxField($name, $label, $options = [], $multiple = true, ...)` | boolean or a list |
| `addImageField(..., $multiple = false)` | attachment ID, or a list of IDs |
| `addFileField(..., $multiple = false)` | attachment ID, or a list of IDs |
| `addRichTextField($name, $label, $editorSettings = [], ...)` | editor HTML |
| `repeater($name, $label, $description = '')` | list of rows |

`formField($type, $name, $label, $attributes, $options, $description)` registers any allowed scalar type: `hidden`, `text`, `textarea`, `html`, `rich-text`, `number`, `select`, `radio`, `checkbox`, `image`, `file`, `color`. An unknown type is ignored and reported. A `repeater` type throws `InvalidArgumentException`; use `repeater()`. `multiple` inside `$attributes` turns a multi-value field on and is removed from the HTML attributes.

`defineTextField()`, and the matching `define*` method for every scalar type, builds the field array and does not register it.

Storage follows the parent: post meta, term meta, menu-item post meta, or an option. Field labels and descriptions use the project text domain. Choice labels do not.

One image or file is an attachment ID. An empty single value is `''`. `multiple: true` stores a list of IDs, and removing every item saves an empty list. An image field drops a non-image. A file field drops a non-attachment. Duplicate IDs are stored once, in the chosen order.

```php
->addImageField('photo', 'Photo')
->addImageField('gallery', 'Gallery', multiple: true)
->addFileField('download', 'Download')
```

`repeater()` returns `WPB\Forms\Repeater`. Subfields use the scalar methods above. `end()` returns the parent repeater, or the form at the root. `min()` shows empty rows until that count; saving fewer rows is allowed. `max()` disables Add and discards extra rows. `max(0)` has no ceiling. Nested repeaters use the same call.

Rich text stays on the parent form. `Repeater::addRichTextField()` throws `InvalidArgumentException`. Inside a repeater the types are text, textarea, html, number, select, radio, checkbox, color, image, and file. `name()` returns the field name. `child($name)` returns a nested repeater.

```php
$details->repeater('authors', 'Authors')
    ->min(1)
    ->max(12)
    ->addTextField('name', 'Name')
    ->addSelectField('role', 'Role', [
        'author' => 'Author',
        'editor' => 'Editor',
    ])
    ->end();
```

```php
get_post_meta($post_id, 'authors', true);
// [
//     ['name' => 'Ada', 'role' => 'author'],
// ]
```

## Blocks

`Block` registers a server-rendered block. Do not add `block.json`. Do not add a build step. There is no static `save`. One block may enable a single inner-blocks area with `innerBlocks()`.

The block name matches `namespace/slug`, lowercase, and each part starts with a letter. An invalid name is ignored and reported. The default category is `widgets`. Core categories: `text`, `media`, `design`, `widgets`, `theme`, `embed`. `icon()` takes a Dashicon slug or SVG. A `dashicons-` prefix is removed. `keywords()` accepts one string or a list, and further calls append.

Attribute names must not be `style`, `className`, `align`, `anchor`, `textColor`, `backgroundColor`, `fontSize`, or `fontFamily`.

`postTypes('book')` or `postTypes(['book', 'page'])` limits the inserter. Further calls add to the list. A missing slug is ignored and reported. When every slug is missing, the block stays available everywhere. The block remains registered, existing content still renders, and editors without a post do not show it.

`attribute($name, $schema)` registers a custom attribute. Accepted types are `string`, `integer`, `number`, and `boolean`. A `string` schema with `enum` becomes a select. The helpers below cover the usual controls.

Alignment, anchor, aria label, additional CSS class, color, typography, spacing, dimensions, border, shadow, background, position, and duotone are on by default. `supports($map)` replaces that set: omitted keys are off. `autoRegister` stays on. The theme enables the same tools in `theme.json` with `settings.appearanceTools`. `position.fixed` and `typography.writingMode` stay off unless set beside it.

`args($key, $value)` or `args([...])` merges extra `register_block_type()` arguments: `api_version`, `parent`, `ancestor`, `allowed_blocks`, `styles`, `variations`, `selectors`, `example`, `uses_context`, `provides_context`, `block_hooks`, and the script and style handle lists. User `args()` override the same key set by the helpers. `attributes` and `supports` are merged, and `autoRegister` stays on.

```php
use WPB\Blocks\Block;

$cta = new Block();
$cta->name('my-theme/cta')
    ->title('Call to Action')
    ->description('Banner with title and button')
    ->category('widgets')
    ->icon('megaphone')
    ->keywords(['cta', 'banner'])
    ->addStringAttribute('heading', 'Heading', 'Get started')
    ->addBooleanAttribute('featured', 'Featured', false)
    ->addIntegerAttribute('max_items', 'Max items', 3)
    ->addEnumAttribute('size', 'Size', ['Small', 'Medium', 'Large'], 'Medium')
    ->render(function (array $attributes, string $content, \WP_Block $block): string {
        $wrapper = get_block_wrapper_attributes(['class' => 'my-cta']);

        return sprintf(
            '<div %1$s><h2>%2$s</h2>%3$s</div>',
            $wrapper,
            esc_html($attributes['heading'] ?? ''),
            $content
        );
    })
    ->register();
```

Use `get_block_wrapper_attributes()` in the callback so support styles print on the wrapper. The callback receives normalized fields, the inner HTML, and the `WP_Block`. Escape every value. An image in the callback is an attachment ID. `$content` is empty until the block calls `innerBlocks()`.

`innerBlocks()` enables one nested area. A second call is ignored and reported. Inner blocks are stored in `post_content`. Field values stay in post meta or the block comment. The render callback and the theme template receive the inner HTML as `$content`. The mount point prints that HTML inside the wrapper.

Other attribute methods: `addNumberAttribute`, `addTextareaAttribute`, `addHtmlAttribute`, `addColorAttribute`, `addRadioAttribute`, `addImageAttribute`, `addFileAttribute`. `addHtmlAttribute()` keeps the tags allowed in post content. `addEnumAttribute` and `addRadioAttribute` take the choice list, then the default. Enum and radio choice text is not translated by the library. Attribute labels are.

Shortcut when name, title, and render are known: `new Block('my-theme/cta', 'Call to Action', $renderCallback)`. `register($name, $title, $render)` does the same on an existing instance and returns `false` when the name or the title is missing. `metaKey()` returns the post meta key, the block name with `/` replaced by `_`.

### Where block data is stored

By default each insertion is stored in post meta. The meta key is the block name with `/` replaced by `_` (`my-theme_cta`). The value is a map of `wpbId` to that insertion's fields. The id is also in the block comment. The render callback receives one insertion.

Call `saveAsContent()` to store that array in the block comment and skip post meta.

A post saved before this split stores one flat field array. The next edit in the block editor copies those values onto each insertion already on the page. Duplicating a block on the same page copies its values into a new id. Pasting it into another post starts from the field defaults.

### Assets and templates

Set the shared directories with `Builder::blockAssets()` and `Builder::blockTemplates()` before `register()`. See [Where the consuming code lives](#where-the-consuming-code-lives).

`assets()` enqueues this block's CSS and JavaScript only when the block renders. The files are `{blockAssets}/{namespace-slug}.css` and `.js`. `assets('style')` or `assets('script')` loads one of them. `assets()` and `assets('both')` load both. Any other kind is ignored and reported. A missing file is skipped. The handle is `wpb-my-theme-cta`. The script prints in the footer. The style prints in the footer when the block renders after `wp_head`.

```php
Builder::blockAssets('assets/dist/blocks');

$cta->assets();
```

That block loads `assets/dist/blocks/my-theme-cta.css` and `assets/dist/blocks/my-theme-cta.js` from the child theme, then the parent.

`stylesheet($url, $handle)` registers a URL you pass and loads it on the front end and in the editor. It is separate from `assets()`. Further calls add another stylesheet. An empty URL is ignored and reported. An empty handle is generated from the block name.

Public HTML, in this order:

1. `render()` when it was set. Return the HTML string.
2. `template('template-parts/blocks/hero')` loads that PHP file from the child theme, then the parent. A trailing `.php` is removed. This slug is the full path. `blockTemplates()` does not prefix it. An empty slug is ignored and reported, and the block falls back to the convention below. A missing file is reported in the admin, and the block prints the mount point.
3. With no `template()` call, the block loads `{blockTemplates}/{namespace-slug}.php` when that file exists. A missing convention file is silent.

`get_template_part()` receives `$args` with `attributes`, `content`, `block`, and `name`. `content` is the inner HTML from `innerBlocks()`. `attributes` matches `data-wpb-props`. Call `get_block_wrapper_attributes()` inside the template when the markup needs alignment, color, or spacing.

With no `render()` and no template, the block prints:

```html
<div class="wpb-block" data-wpb-block="my-theme/team" data-wpb-props="{...}"></div>
```

`data-wpb-props` is the field JSON. Image fields there are `{id, url, alt, width, height, srcset}` at size `large`. `0` or an attachment with no URL becomes `null`. There is no `data-wpb-media` attribute. On the block renderer REST route the mount also contains `<p class="wpb-block-placeholder">Title</p>`. That paragraph is absent on the public page.

A block with a name and a title registers even with no `render()` callback and no repeater.

### Block repeater

`repeater()` returns `WPB\Blocks\Repeater`. It can contain another repeater. `end()` returns the parent repeater, or the `Block` at the root. `min()` and `max()` limit the editor list. `max(0)` has no ceiling. On the front, a shorter list still renders.

Item methods: `addStringAttribute`, `addNumberAttribute`, `addIntegerAttribute`, `addBooleanAttribute`, `addEnumAttribute`, `addTextareaAttribute`, `addHtmlAttribute`, `addColorAttribute`, `addRadioAttribute`, `addFileAttribute`, `addImageAttribute`. A true boolean adds `wpb-repeater__item--{name}` to the item. Sibling names are unique.

In post meta and in `render()`, an image is an attachment ID (`0` means none). In the theme template and in `data-wpb-props`, that field is the image object or `null`.

`views/blocks/repeater.php` is not the public HTML. `Repeater::renderItems()` includes it for a list of normalized items.

Blocks stored in post meta, and any block with a repeater, load the package editor script. Scalar blocks that call `saveAsContent()` and have no repeater stay PHP-only.

### Core block templates

Call `Block::hookCoreTemplates()` when the theme replaces core blocks and does not construct a `Block`. `new Block()` already attaches the filter.

`core/paragraph` uses `template-parts/blocks/core-paragraph.php`. `core/image`, `core/group`, and `core/navigation` follow `core-{slug}.php` under `Builder::blockTemplates()`. No file means the WordPress HTML is unchanged, with no admin notice. A template that prints nothing leaves the block empty.

`$args` contains `attributes` (as WordPress stored them), `content` (rendered HTML, including inner blocks), `block` (`WP_Block`), and `name`. Blocks registered through `WPB\Blocks\Block` are not replaced. Core blocks do not get a React mount point.

## Comments

```php
use WPB\Comments\Comment;

(new Comment())->disable();
```

`disable()` turns off comment and trackback support, the dashboard widget, `comments_open`, `pings_open`, and the Comments admin menu.

## Performance

Opt in. An empty constructor does nothing. A list entry calls that method with its default. Map a name to an integer when the method takes one. `false` skips that entry. `enableAll()` turns on every feature with its default. A number set before `enableAll` stays.

```php
use WPB\Performance\Performance;

new Performance([
    'disableEmoji',
    'cleanHead',
    'disableEmbeds',
    'heartbeat' => 120,
    'revisions' => 5,
    'emptyTrash' => 7,
    'images',
    'enableCache' => 3600,
]);
```

Direct calls are the same: `(new Performance())->disableEmoji()`.

- `disableEmoji()` removes emoji scripts, inline styles, feed and mail rewriting, the TinyMCE emoji plugin, and emoji CDN hints.
- `cleanHead()` removes the RSD, Windows Live Writer, generator, shortlink, and adjacent-post tags from `wp_head`.
- `disableEmbeds()` removes oEmbed discovery and deregisters `wp-embed`.
- `heartbeat(int $seconds = 60)` sets the interval. Values outside 1–3600 use 60.
- `revisions(int $limit = 5)` caps revisions. `0` turns them off. A `WP_POST_REVISIONS` value of `0` or `false` stays off. Older revisions are trimmed the next time that post is saved.
- `emptyTrash(int $days = 7)` replaces the daily trash cleanup. `EMPTY_TRASH_DAYS` is already defined when the theme loads, so this class does not change that constant. `0` deletes trash on the next run.
- `images()` turns on the image methods below. A dimension, quality, or LCP size already set on that instance stays. Defaults: 2048-pixel edge, quality 75, size `large`. It also adds an Image files box on the dashboard. The button regenerates existing JPEG, PNG, WebP, and AVIF uploads in batches. The original file stays.
- `limitImageDimension(int $pixels = 2048)` caps the scaled full image. The original remains for editing.
- `stripImageMetadata()` rotates a new JPEG from EXIF, then removes embedded metadata.
- `modernImageFormat()` saves new JPEG and PNG sizes as AVIF when the editor can write it, otherwise WebP. An upload that is already AVIF or WebP is not encoded again.
- `imageQuality(int $quality = 75)` applies to AVIF and WebP. Values outside 1–100 use 75.
- `disableExtraImageSizes()` removes `medium_large`, 1536, and 2048. Thumbnail, medium, and large stay.
- `capImageDensity()` drops srcset candidates wider than twice the requested width.
- `preferModernImage()` points front-end `src` and `srcset` at an existing AVIF sibling, or WebP when only WebP exists.
- `responsiveImageSizes()` fills a missing `sizes` attribute from the image width.
- `prioritizeLcpImage(string $size = 'large')` preloads the queried post thumbnail and marks it `fetchpriority="high"`.
- `lazyLoadImages()` adds `loading="lazy"` and `decoding="async"` only when WordPress left them off, the image has width and height, and it is not the LCP image.
- `enableCache(int $seconds = 3600)` is the only call that starts page cache. A lifetime below 1 becomes 3600.

Page cache stores anonymous `GET` HTML after WordPress boots. A fresh file is sent at `template_redirect`. Query strings, logged-in users, admin, AJAX, cron, REST, previews, feeds, and URLs with a file extension other than `.html` are skipped. A file is stored only for status 200 and an HTML content type. Files live in `wp-content/cache/wpb/` as the MD5 of the URL plus `.html`, with the readable URL in the matching `.json`. Each page has a **Disable cache** checkbox. Saving a public post clears that post URL, the post type archive and its `/page/N/` URLs, and the pages chosen for that post type.

`enableCache()` adds **Tools → Cache**. Use `PageCache` when cache is the only performance feature:

```php
use WPB\Performance\PageCache;

$cache = new PageCache(3600);
$cache->register();
```

`ttl($seconds)` changes the lifetime used for later reads and ignores a value below 1. `enabled()` reports whether the cache option is on. `entries()` lists cached URLs. `fresh($url)` reports whether the file is inside the lifetime. `flush()` deletes every stored file. `forgetUrl($url)` deletes one URL. `forgetArchive($postType)` deletes that post type archive and its `/page/N/` URLs. `forgetListing($url)` deletes a listing URL. `forgetLinked($postType)` deletes the pages chosen for that post type. The enabled option is `wpb_page_cache_enabled`. The per-type page list option is `wpb_page_cache_pages_{post_type}`. The post meta key is `wpb_page_cache_disabled`. The screen slug is `wpb-page-cache`.

## Security

`(new Security())->enableAll();` turns on every security method. A method named in the constructor list is the same as calling it. `false` skips that entry.

```php
use WPB\Security\Security;

new Security([
    'disableXmlRpc',
    'disableUserEnumeration',
    'disableFileEdit',
]);
```

- `disableXmlRpc()` returns 403 from `xmlrpc.php`, removes XML-RPC methods, drops `X-Pingback`, and removes the RSD link.
- `disableUserEnumeration()` sends anonymous `/?author=1` to the home URL. Author archives that already use the slug stay public. Guests receive 401 for `/wp/v2/users`. Logged-in users keep that route. `/wp/v2/users/me` is left to WordPress.
- `disableFileEdit()` denies `edit_themes`, `edit_plugins`, and `edit_files`. Installing and updating plugins and themes stays available.

## HTTP headers

Call `set()`, `setIfAbsent()`, and `remove()` in any order, then `register()`. The last operation for a name wins. Matching ignores case. The filter is `wp_headers`, on the public response only. Admin, REST, and `admin-ajax` do not pass through it.

```php
use WPB\Http\Header;

$header = new Header();
$header->remove('X-Pingback');
$header->set('X-Frame-Options', 'SAMEORIGIN');
$header->setIfAbsent('Cache-Control', 'public, max-age=600, stale-while-revalidate=3600');
$header->register();
```

`set()` replaces a header already on the response. `setIfAbsent()` sends the value only when that name is missing. An empty value is kept. Operations added after `register()` still apply when WordPress sends the headers.

A name must not be empty and must not contain a colon or a line break. A value must not contain a line break. Those calls throw `InvalidArgumentException`.

## Content-Security-Policy

Call `add()` for each directive, then `register()`. Sources for the same directive are merged in first-seen order. A repeated source is kept once. An empty source list does not create the directive. An empty policy does not register a header.

```php
use WPB\Http\Csp;

$csp = new Csp();
$csp->add('default-src', ['self']);
$csp->add('script-src', ['self', 'https://cdn.example.com']);
$csp->add('style-src', ['self', 'unsafe-inline']);
$csp->register();
```

Keywords are stored in single quotes: `self`, `none`, `unsafe-inline`, `unsafe-eval`, `strict-dynamic`, `wasm-unsafe-eval`, `unsafe-hashes`, and `report-sample`. A nonce (`nonce-…`) or a hash (`sha256-`, `sha384-`, `sha512-`) is quoted the same way. Passing `'self'` is the same as `self`.

A directive may contain only letters, numbers, and hyphens. A source must not be empty and must not contain whitespace, a semicolon, or a comma. Those calls throw `InvalidArgumentException`.

`register()` sets `Content-Security-Policy` on one `Header`. A later `add()` is sent after `register()` runs again. The second call updates that header.

## Rate limit

Nothing runs until you call a policy or `allow()`.

```php
use WPB\Security\RateLimit;

(new RateLimit())
    ->login()
    ->comments()
    ->rest();
```

Put trusted proxies in `wp-config.php`. An empty or missing constant trusts no proxy, so the client is `REMOTE_ADDR`.

```php
define('WPB_TRUSTED_PROXIES', 'private_ranges');
```

`private_ranges` is loopback, link-local, and private networks. A comma-separated list of addresses and CIDR ranges also works. `trustedProxies()` on the instance replaces the constant for that object. Only `X-Forwarded-For` is read, and only when `REMOTE_ADDR` is trusted. The client is the rightmost address in that chain that is not itself a trusted proxy. `clientIp()` returns that address.

Counters are WordPress transients for one fixed window. The window starts at the first hit. Later hits do not extend it.

- `login(int $maxAttempts = 5, int $interval = 60)` counts failed `wp-login.php` attempts. The same username and IP can fail `$maxAttempts` times. That IP can fail `5 * $maxAttempts` times across usernames. A successful login clears both. Password reset allows `$maxAttempts` requests per 15 minutes for that IP. A blocked login stays on the form as a `WP_Error`. The first call to `login()`, `comments()`, or `rest()` in the process wins.
- `comments(int $limit = 5, int $window = 600)` counts comment submits per IP, including logged-in authors. The submit past the limit ends with 429 and `Retry-After`.
- `rest(int $limit = 60, int $window = 60)` counts anonymous REST and `admin-ajax` on one shared bucket per IP. Logged-in requests are not counted. REST over the limit is a `WP_Error` with status 429. `admin-ajax` ends with 429. Both send `Retry-After`.
- `form(string $name, int $limit = 5, int $window = 600)` counts one named public form and returns `false` when the window is full. Call it before accepting the POST.
- `allow(string $key, int $limit, int $window)` counts an exact key and returns `false` when the window is full. `clear(string $key)` deletes that bucket.

```php
$limit = new RateLimit();

if (!$limit->form('contact', 5, 600)) {
    // Ask the visitor to wait.
}
```

## Finish

Implement only the features the task asked for. Each registration calls `register()`, `edit()`, `disable()`, or the security and performance constructor. Templates escape stored values. After the code is in place, read `README.md` only to check an edge case this file does not decide.
