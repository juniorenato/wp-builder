<?php

/**
 * Existing post type editor.
 *
 * @author  Renato Rodrigues Jr <juniorenato@msn.com>
 * @license GPL-3.0-or-later
 * @package WPB\PostTypes
 */

namespace WPB\PostTypes;

use WPB\Builder;

/**
 * Overrides arguments of an already registered post type.
 *
 * @author Renato Rodrigues Jr <juniorenato@msn.com>
 *
 * @see https://developer.wordpress.org/reference/functions/get_post_type_object/
 * @see https://developer.wordpress.org/reference/hooks/register_post_type_post_type_args/
 */
class EditPostType extends PostType
{
    /**
     * Whether `edit()` has already been queued on `init`.
     */
    private bool $editQueued = false;

    /**
     * Optionally loads and updates a post type immediately.
     *
     * @param string|null              $postType Post type key.
     * @param array<string, mixed>|null $args    Arguments to merge.
     */
    public function __construct(?string $postType = null, ?array $args = null)
    {
        $this->valueType = 'post';

        $this->init();

        if ($postType) {
            $this->setPostType($postType);
        }

        if ($postType && $args) {
            $this->args($args);
            $this->edit();
        }
    }

    /**
     * Resets the editor state.
     *
     * @return static
     */
    protected function init(): static
    {
        $this->postType = '';
        $this->singular = '';
        $this->plural = '';
        $this->male = true;
        $this->labels = [];
        $this->defaultLabelsBuilt = false;
        $this->rewrite = [];
        $this->taxonomies = [];
        $this->supports = [];
        $this->args = [];

        return $this;
    }

    /**
     * Loads the current arguments of an existing post type.
     *
     * @param string $postType Post type key.
     *
     * @return static
     *
     * @see https://developer.wordpress.org/reference/functions/get_post_type_object/
     */
    #[\Override]
    public function setPostType(string $postType): static
    {
        $postType = sanitize_key($postType);
        $this->postType = $postType;
        $object = get_post_type_object($postType);

        if (!$object) {
            return $this;
        }

        $stored = (array) $object;
        $stored['labels'] = (array) ($stored['labels'] ?? []);

        foreach ($stored as $key => $val) {
            if (in_array($key, self::ARGS, true)) {
                $this->args($key, $val);
            }
        }

        return $this;
    }

    /**
     * Applies pending argument changes to the post type.
     *
     * @param string|null               $postType Post type key.
     * @param array<string, mixed>|null $args     Arguments to merge.
     *
     * @see https://developer.wordpress.org/reference/hooks/register_post_type_post_type_args/
     */
    public function edit(?string $postType = null, ?array $args = null): void
    {
        if ($postType) {
            $this->setPostType($postType);
        }

        if ($args) {
            $this->args($args);
        }

        if ($this->metaBoxes || $this->metaFields) {
            $this->registerMetaBoxes();
        }

        if ($this->editQueued) {
            return;
        }

        $this->editQueued = true;
        Builder::onInit([$this, 'prepareEdit'], Builder::INIT_POST_TYPE);
    }

    /**
     * Attaches the post type filter before built-in types are registered.
     *
     * When this runs after registration, the live post type object is updated
     * because `register_{type}_post_type_args` has already fired.
     *
     * @see https://developer.wordpress.org/reference/hooks/register_post_type_post_type_args/
     */
    public function prepareEdit(): void
    {
        if ($this->postType === '') {
            return;
        }

        if (!$this->defaultLabelsBuilt && $this->singular !== '') {
            $this->buildDefaultLabels();
        }

        $object = get_post_type_object($this->postType);

        if ($object instanceof \WP_Post_Type) {
            $this->applyToRegisteredPostType($object);

            return;
        }

        add_filter('register_' . $this->postType . '_post_type_args', [$this, 'registerArgs']);
    }

    /**
     * Filters registered post type arguments.
     *
     * @param array<string, mixed> $args Current post type arguments.
     *
     * @return array<string, mixed> Merged arguments.
     *
     * @see https://developer.wordpress.org/reference/hooks/register_post_type_post_type_args/
     */
    public function registerArgs(array $args): array
    {
        if (!$this->defaultLabelsBuilt && $this->singular !== '') {
            $this->buildDefaultLabels();
        }

        return array_merge($args, $this->args);
    }

    /**
     * Writes edited arguments onto a post type that is already registered.
     *
     * @param \WP_Post_Type $postType Registered post type.
     *
     * @see https://developer.wordpress.org/reference/functions/get_post_type_labels/
     */
    private function applyToRegisteredPostType(\WP_Post_Type $postType): void
    {
        foreach ($this->args as $key => $value) {
            if ($key === 'labels' || !in_array($key, self::ARGS, true) || !property_exists($postType, $key)) {
                continue;
            }

            $postType->$key = $value;
        }

        if (!isset($this->args['labels']) || !is_array($this->args['labels'])) {
            return;
        }

        $postType->labels = $this->args['labels'];
        $postType->labels = get_post_type_labels($postType);
        $postType->label = $postType->labels->name;
    }
}
