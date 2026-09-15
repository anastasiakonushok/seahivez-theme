<?php
/**
 * Full gallery editorial grid with Fancybox.
 *
 * @package seahivez-theme
 */

$items = seahivez_get_gallery_page_items();

if ( empty( $items ) ) {
	return;
}
?>

<section class="gallery-page section-spacing bg-warm-white" aria-label="<?php esc_attr_e( 'Gallery', 'seahivez-theme' ); ?>">
	<div class="site-container">
		<ul class="gallery-page__grid grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 lg:gap-4" role="list">
			<?php foreach ( $items as $index => $item ) : ?>
				<?php
				$thumb   = ! empty( $item['thumbnail'] ) ? $item['thumbnail'] : $item['image'];
				$full    = ! empty( $item['full'] ) ? $item['full'] : $item['image'];
				$caption = ! empty( $item['caption'] ) ? $item['caption'] : $item['alt'];
				?>
				<li class="gallery-page__cell reveal<?php echo $index % 3 ? ' reveal-delay-' . min( $index % 3, 2 ) : ''; ?>">
					<?php
					get_template_part(
						'template-parts/cards/gallery-item',
						null,
						array(
							'image'   => $thumb,
							'full'    => $full,
							'alt'     => (string) ( $item['alt'] ?? '' ),
							'caption' => (string) $caption,
						)
					);
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
