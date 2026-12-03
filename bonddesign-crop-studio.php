<?php
/**
 * Plugin Name: Bonddesign Crop Studio
 * Description: Manual crop editor for registered WordPress image sizes.
 * Version: 0.3.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bonddesign-crop-studio
 *
 * @package Bonddesign\ManualCrops
 * Author: bonddesign
 */

namespace Bonddesign\ManualCrops;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'upload.php?page=bonddesign-crop-studio' ) ),
			esc_html__( 'Settings', 'bonddesign-crop-studio' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}
);

add_action(
	'admin_menu',
	function () {
		add_media_page(
			'Bonddesign Crop Studio',
			'Bonddesign Crop Studio',
			'upload_files',
			'bonddesign-crop-studio',
			__NAMESPACE__ . '\\render_page'
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'media_page_bonddesign-crop-studio' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		$url = plugin_dir_url( __FILE__ );
		wp_enqueue_script( 'bdmc-cropper', $url . 'assets/cropperjs/cropper.js', array(), '2.3.1', true );
		wp_enqueue_style( 'bdmc-editor', $url . 'assets/editor.css', array(), '0.3.1' );
		wp_enqueue_script( 'bdmc-editor', $url . 'bonddesign-crop-studio.js', array( 'bdmc-cropper', 'media-views', 'wp-i18n' ), '0.3.1', true );
		wp_set_script_translations( 'bdmc-editor', 'bonddesign-crop-studio' );
		wp_localize_script(
			'bdmc-editor',
			'bdmcEditor',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'adminUrl' => admin_url(),
				'nonce'    => wp_create_nonce( 'bdmc_edit' ),
			)
		);
	}
);

add_filter(
	'media_row_actions',
	function ( array $actions, WP_Post $post ): array {
		if ( strpos( (string) get_post_mime_type( $post ), 'image/' ) !== 0 || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$actions['bdmc_editor'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( editor_url( $post->ID ) ),
			esc_html__( 'Manual crops', 'bonddesign-crop-studio' )
		);

		return $actions;
	},
	10,
	2
);

add_filter(
	'attachment_fields_to_edit',
	function ( array $fields, WP_Post $post ): array {
		if ( strpos( (string) get_post_mime_type( $post ), 'image/' ) !== 0 || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}

		$url                   = editor_url( $post->ID );
		$fields['bdmc_editor'] = array(
			'label' => __( 'Manual crops', 'bonddesign-crop-studio' ),
			'input' => 'html',
			'html'  => sprintf(
				'<a class="button" href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Open crop editor', 'bonddesign-crop-studio' )
			),
			'helps' => __( 'Edit registered WordPress image sizes for this attachment.', 'bonddesign-crop-studio' ),
		);

		return $fields;
	},
	10,
	2
);

/**
 * Build a link to edit an attachment.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function editor_url( $id ) {
	return add_query_arg(
		array(
			'page'          => 'bonddesign-crop-studio',
			'attachment_id' => $id,
			'bdmc_link'     => wp_create_nonce( 'bdmc_open' ),
		),
		admin_url( 'upload.php' )
	);
}

/**
 * Display the media crop editor.
 *
 * @return void
 */
function render_page(): void {
	$sizes               = wp_get_registered_image_subsizes();
	$attachment_id       = isset( $_GET['attachment_id'], $_GET['bdmc_link'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['bdmc_link'] ) ), 'bdmc_open' ) ? absint( $_GET['attachment_id'] ) : 0;
	$attachment          = $attachment_id && current_user_can( 'edit_post', $attachment_id ) && wp_attachment_is_image( $attachment_id ) ? get_post( $attachment_id ) : null;
	$attachment_url      = $attachment instanceof WP_Post ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
	$attachment_title    = $attachment instanceof WP_Post ? get_the_title( $attachment ) : '';
	$attachment_edit_url = $attachment instanceof WP_Post ? get_edit_post_link( $attachment_id, '' ) : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Bonddesign Crop Studio', 'bonddesign-crop-studio' ); ?></h1>

		<div style="max-width: 1200px;">
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Image', 'bonddesign-crop-studio' ); ?></th>
					<td>
						<div class="crop-toolbar">
							<button type="button" class="button button-primary" id="crop-choose-media"><?php esc_html_e( 'Choose from Media Library', 'bonddesign-crop-studio' ); ?></button>
							<span><?php esc_html_e( 'or paste ID', 'bonddesign-crop-studio' ); ?></span>
							<input type="number" id="crop-attachment-id" class="crop-id-field" min="1" value="<?php echo esc_attr( $attachment_id ); ?>" aria-label="<?php esc_attr_e( 'Attachment ID', 'bonddesign-crop-studio' ); ?>">
						</div>
						<div id="crop-selected" class="crop-selected<?php echo $attachment instanceof WP_Post ? ' is-visible' : ''; ?>">
							<img id="crop-selected-thumb" src="<?php echo esc_url( (string) $attachment_url ); ?>" alt="">
							<div>
								<strong id="crop-selected-title"><?php echo esc_html( $attachment_title ? $attachment_title : __( 'No image selected', 'bonddesign-crop-studio' ) ); ?></strong>
								<span id="crop-selected-meta"><?php echo $attachment_id ? esc_html( 'ID ' . $attachment_id ) : ''; ?></span>
								<p style="margin:8px 0 0;">
									<a id="crop-selected-edit" href="<?php echo esc_url( $attachment_edit_url ? $attachment_edit_url : '#' ); ?>"<?php echo $attachment_edit_url ? '' : ' style="display:none;"'; ?>><?php esc_html_e( 'Edit media details', 'bonddesign-crop-studio' ); ?></a>
								</p>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'Choose an image visually from the media library. The ID field is kept only for direct links and debugging.', 'bonddesign-crop-studio' ); ?></p>
						<button type="button" class="button button-primary" id="crop-load"><?php esc_html_e( 'Load image', 'bonddesign-crop-studio' ); ?></button>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Image size', 'bonddesign-crop-studio' ); ?></th>
					<td>
						<select id="crop-size">
							<?php foreach ( $sizes as $name => $size ) : ?>
								<?php
								$width  = (int) ( $size['width'] ?? 0 );
								$height = (int) ( $size['height'] ?? 0 );

								if ( ! $width || ! $height ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $name ); ?>" data-width="<?php echo esc_attr( $width ); ?>" data-height="<?php echo esc_attr( $height ); ?>">
									<?php echo esc_html( $name . ' — ' . $width . '×' . $height ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<button type="button" class="button" id="crop-save"><?php esc_html_e( 'Save crop', 'bonddesign-crop-studio' ); ?></button>
						<button type="button" class="button" id="crop-reset"><?php esc_html_e( 'Restore default crop', 'bonddesign-crop-studio' ); ?></button>
					</td>
				</tr>
			</table>

			<div role="status" aria-live="polite" id="crop-status" style="margin: 16px 0;"></div>

			<div class="crop-layout">
				<div class="crop-canvas">
					<img id="crop-image" src="" alt="">
				</div>

				<div class="crop-sidebar">
					<h2 style="margin-top: 0;"><?php esc_html_e( 'Preview', 'bonddesign-crop-studio' ); ?></h2>
					<div id="crop-preview" class="crop-preview"></div>

					<hr>

					<p><strong><?php esc_html_e( 'Current crop:', 'bonddesign-crop-studio' ); ?></strong></p>
					<pre id="crop-data" style="white-space: pre-wrap; background: #f6f7f7; padding: 12px;"></pre>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Read saved selections, including legacy data.
 *
 * @param int $id Attachment ID.
 * @return array
 */
function selections( $id ) {
	$key    = metadata_exists( 'post', $id, '_bdmc_crops' ) ? '_bdmc_crops' : '_manual_crops';
	$values = get_post_meta( $id, $key, true );
	return is_array( $values ) ? $values : array();
}

/**
 * Require an editable, locally available attachment.
 *
 * @param int $id Attachment ID.
 * @return int
 */
function editable_image( $id ) {
	if ( ! $id || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
		wp_send_json_error( array( 'message' => __( 'Choose an editable image.', 'bonddesign-crop-studio' ) ), 403 );
	}
	if ( ! is_file( (string) get_attached_file( $id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'The source image is unavailable on this server.', 'bonddesign-crop-studio' ) ) );
	}
	return $id;
}

add_action(
	'wp_ajax_bdmc_load',
	function () {
		check_ajax_referer( 'bdmc_edit', 'nonce' );
		$id       = editable_image( isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0 );
		$metadata = wp_get_attachment_metadata( $id );
		wp_send_json_success(
			array(
				'url'        => wp_get_attachment_image_url( $id, 'full' ),
				'attachment' => array(
					'id'           => $id,
					'title'        => get_the_title( $id ),
					'editUrl'      => get_edit_post_link( $id, '' ),
					'thumbnailUrl' => wp_get_attachment_image_url( $id, 'thumbnail' ),
					'width'        => $metadata['width'] ?? 0,
					'height'       => $metadata['height'] ?? 0,
				),
				'crops'      => selections( $id ),
			)
		);
	}
);

/**
 * Write a derivative independent of other registered sizes.
 *
 * @param int    $id Attachment ID.
 * @param string $name Registered size key.
 * @param array  $size Target dimensions.
 * @param array  $rect Source rectangle.
 * @param array  $metadata Attachment metadata.
 * @return array|\WP_Error
 */
function render_crop( $id, $name, $size, $rect, $metadata ) {
	$source = get_attached_file( $id );
	$editor = wp_get_image_editor( $source );
	if ( is_wp_error( $editor ) ) {
		return $editor;
	}
	$bounds = $editor->get_size();
	if ( $rect['x'] < 0 || $rect['y'] < 0 || $rect['width'] < 1 || $rect['height'] < 1 ||
		$rect['x'] + $rect['width'] > $bounds['width'] || $rect['y'] + $rect['height'] > $bounds['height'] ) {
		return new \WP_Error( 'bdmc_bounds', __( 'Select an area inside the source image.', 'bonddesign-crop-studio' ) );
	}
	$result = $editor->crop( $rect['x'], $rect['y'], $rect['width'], $rect['height'], $size['width'], $size['height'] );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$suffix   = 'bdmc-' . $id . '-' . sanitize_key( $name );
	$dir      = dirname( $source );
	$path     = $editor->generate_filename( $suffix );
	$existing = $metadata['sizes'][ $name ]['file'] ?? '';
	$entry    = selections( $id )[ $name ] ?? array();
	// Reuse only a file previously written by this editor for this exact slot.
	if ( $existing && ( $entry['file'] ?? '' ) === $existing && basename( $existing ) === $existing && false !== strpos( $existing, '-' . $suffix . '.' ) && basename( $source ) !== $existing && 1 === count( array_keys( wp_list_pluck( $metadata['sizes'], 'file' ), $existing, true ) ) ) {
		$path = $dir . '/' . $existing;
	} else {
		$path = $dir . '/' . wp_unique_filename( $dir, basename( $path ) );
	}
	$saved = $editor->save( $path );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	unset( $saved['path'] );
	return $saved;
}

/**
 * Validate the requested fixed-dimension image size.
 *
 * @param string $name Registered size key.
 * @return array
 */
function selected_size( $name ) {
	$sizes = wp_get_registered_image_subsizes();
	if ( empty( $sizes[ $name ]['width'] ) || empty( $sizes[ $name ]['height'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Choose a registered size with fixed dimensions.', 'bonddesign-crop-studio' ) ) );
	}
	return array( $name, $sizes[ $name ] );
}

add_action(
	'wp_ajax_bdmc_save',
	function () {
		check_ajax_referer( 'bdmc_edit', 'nonce' );
		$id                  = editable_image( isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0 );
		list( $name, $size ) = selected_size( isset( $_POST['size_name'] ) ? sanitize_key( wp_unslash( $_POST['size_name'] ) ) : '' );
		$rect                = array(
			'x'      => isset( $_POST['x'] ) ? intval( $_POST['x'] ) : -1,
			'y'      => isset( $_POST['y'] ) ? intval( $_POST['y'] ) : -1,
			'width'  => isset( $_POST['width'] ) ? intval( $_POST['width'] ) : 0,
			'height' => isset( $_POST['height'] ) ? intval( $_POST['height'] ) : 0,
		);
		$metadata            = wp_get_attachment_metadata( $id );
		$saved               = render_crop( $id, $name, $size, $rect, $metadata );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
		}
		$all                        = selections( $id );
		$all[ $name ]               = $rect + array( 'file' => $saved['file'] );
		$metadata['sizes'][ $name ] = $saved;
		wp_update_attachment_metadata( $id, $metadata );
		update_post_meta( $id, '_bdmc_crops', $all );
		wp_send_json_success(
			array(
				'crop' => $all[ $name ],
				'url'  => wp_get_attachment_image_url( $id, $name ),
			)
		);
	}
);

add_action(
	'wp_ajax_bdmc_restore',
	function () {
		check_ajax_referer( 'bdmc_edit', 'nonce' );
		$id                  = editable_image( isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0 );
		list( $name, $size ) = selected_size( isset( $_POST['size_name'] ) ? sanitize_key( wp_unslash( $_POST['size_name'] ) ) : '' );
		$all                 = selections( $id );
		if ( isset( $all[ $name ] ) ) {
			$metadata = wp_get_attachment_metadata( $id );
			$editor   = wp_get_image_editor( get_attached_file( $id ) );
			if ( is_wp_error( $editor ) ) {
				wp_send_json_error( array( 'message' => $editor->get_error_message() ) );
			}
			$default = $editor->make_subsize( $size );
			if ( is_wp_error( $default ) ) {
				// WordPress omits a subsize when resizing would not change the source.
				if ( 'error_getting_dimensions' !== $default->get_error_code() ) {
					wp_send_json_error( array( 'message' => $default->get_error_message() ) );
				}
				unset( $metadata['sizes'][ $name ] );
			} else {
				$metadata['sizes'][ $name ] = $default;
			}
			wp_update_attachment_metadata( $id, $metadata );
			$old = $all[ $name ]['file'] ?? '';
			if ( $old && basename( $old ) === $old && false !== strpos( $old, '-bdmc-' . $id . '-' ) && basename( get_attached_file( $id ) ) !== $old && ! in_array( $old, wp_list_pluck( $metadata['sizes'], 'file' ), true ) ) {
				wp_delete_file_from_directory( dirname( get_attached_file( $id ) ) . '/' . $old, dirname( get_attached_file( $id ) ) );
			}
			unset( $all[ $name ] );
			update_post_meta( $id, '_bdmc_crops', $all );
		}
		wp_send_json_success();
	}
);

// Reapply selections when WordPress regenerates registered image sizes.
add_filter(
	'wp_generate_attachment_metadata',
	function ( $metadata, $id ) {
		$all = selections( $id );
		if ( ! $all || empty( $metadata['width'] ) || ! wp_attachment_is_image( $id ) ) {
			return $metadata;
		}
		$sizes = wp_get_registered_image_subsizes();
		foreach ( $all as $name => $rect ) {
			if ( empty( $sizes[ $name ]['width'] ) || empty( $sizes[ $name ]['height'] ) ||
			! isset( $rect['x'], $rect['y'], $rect['width'], $rect['height'] ) ) {
				continue;
			}
			$previous = $metadata;
			if ( ! empty( $rect['file'] ) ) {
				$previous['sizes'][ $name ]['file'] = $rect['file'];
			}
			$saved = render_crop( $id, $name, $sizes[ $name ], $rect, $previous );
			if ( ! is_wp_error( $saved ) ) {
				$metadata['sizes'][ $name ] = $saved;
				$all[ $name ]['file']       = $saved['file'];
			}
		}
		update_post_meta( $id, '_bdmc_crops', $all );
		return $metadata;
	},
	10,
	2
);
