<?php
/**
 * Uninstall.
 *
 * The plugin keeps no options, tables or scheduled events of its own. Box settings are stored on each box product
 * (`_codiffy_box_*` meta) and are deliberately kept, together with order history, so reinstalling restores the boxes.
 * Without the plugin, box products cannot be bought.
 *
 * @package Codiffy_Box_Builder
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Nothing to remove: see the note above.
