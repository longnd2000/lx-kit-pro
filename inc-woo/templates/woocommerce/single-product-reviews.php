<?php
/**
 * Display single product reviews (comments)
 */
defined( 'ABSPATH' ) || exit;

global $product;

// Bỏ điều kiện comments_open để debug
// if ( ! comments_open() ) {
// 	return;
// }

$rating_count = $product->get_rating_count();
$review_count = $product->get_review_count();
$average      = $product->get_average_rating();

$rating_counts = $product->get_rating_counts();
// Make sure we have 1 to 5
for ( $i = 1; $i <= 5; $i++ ) {
    if ( ! isset( $rating_counts[ $i ] ) ) {
        $rating_counts[ $i ] = 0;
    }
}

$can_review = false;
if ( get_option( 'woocommerce_review_rating_verification_required' ) === 'no' ) {
    $can_review = true;
} else {
    if ( current_user_can( 'manage_woocommerce' ) ) {
        $can_review = true;
    } elseif ( is_user_logged_in() && wc_customer_bought_product( '', get_current_user_id(), $product->get_id() ) ) {
        $can_review = true;
    }
}

// Mỗi tài khoản chỉ được đánh giá tối đa số lần tương ứng với số đơn hàng đã mua sản phẩm đó
if ( $can_review && is_user_logged_in() && ! current_user_can( 'manage_woocommerce' ) ) {
    $has_reviewed = get_comments( array(
        'user_id' => get_current_user_id(),
        'post_id' => $product->get_id(),
        'status'  => 'any',
        'type'    => 'review',
        'count'   => true,
    ) );
    
    $purchase_count = function_exists( 'lx_get_product_purchase_count' ) 
        ? lx_get_product_purchase_count( $product->get_id(), get_current_user_id() ) 
        : 1;

    if ( $has_reviewed >= $purchase_count ) {
        $can_review = false;
    }
}
?>
<div id="reviews" class="woocommerce-Reviews lx_reviews">
    <!-- SVG Gradient for Half Star -->
    <svg style="width:0;height:0;position:absolute;" aria-hidden="true" focusable="false">
      <linearGradient id="half-gradient" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="50%" stop-color="#f5a623" />
        <stop offset="50%" stop-color="#ddd" />
      </linearGradient>
    </svg>
    
    <div class="lx_reviews_header">
        <h2 class="lx_reviews_header_title"><?php esc_html_e('Đánh giá', 'lx-landing'); ?></h2>
        
        <div class="lx_reviews_overview_row">
            <!-- Left: Average Rating -->
            <div class="lx_reviews_avg">
                <div class="lx_reviews_avg_score"><?php echo number_format($average, 1); ?></div>
                <div class="lx_reviews_avg_stars">
                    <?php 
                    $star_filled = '<svg class="lx_star_filled lx_star_icon" viewBox="0 0 24 24" width="20" height="20"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
                    $star_half = '<svg class="lx_star_half lx_star_icon" viewBox="0 0 24 24" width="20" height="20"><path d="M22 9.24l-7.19-.62L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21 12 17.27 18.18 21l-1.63-7.03L22 9.24zM12 15.4V6.1l1.71 4.04 4.38.38-3.32 2.88 1 4.28L12 15.4z"/></svg>';
                    $star_empty = '<svg class="lx_star_empty lx_star_icon" viewBox="0 0 24 24" width="20" height="20"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';

                    $display_avg = round($average, 1);
                    $full_stars = floor($display_avg);
                    $half_star = ($display_avg - $full_stars) >= 0.5 ? 1 : 0;
                    $empty_stars = 5 - $full_stars - $half_star;
                    
                    echo str_repeat($star_filled, $full_stars);
                    if ($half_star) echo $star_half;
                    echo str_repeat($star_empty, $empty_stars);
                    ?>
                </div>
                <div class="lx_reviews_avg_count"><?php echo esc_html__('Theo', 'lx-landing') . ' ' . number_format_i18n($review_count) . ' ' . esc_html__('đánh giá', 'lx-landing'); ?></div>
            </div>

            <!-- Middle: Progress Bars -->
            <div class="lx_reviews_summary_bars">
                <?php 
                $small_star_filled = '<svg class="lx_star_filled lx_star_icon" viewBox="0 0 24 24" width="14" height="14"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
                $small_star_empty = '<svg class="lx_star_empty lx_star_icon" viewBox="0 0 24 24" width="14" height="14"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
                for ( $i = 5; $i >= 1; $i-- ) : 
                    $count = $rating_counts[$i];
                    $percentage = ($rating_count > 0) ? ($count / $rating_count) * 100 : 0;
                ?>
                <div class="lx_reviews_summary_bar">
                    <span class="lx_reviews_summary_bar_label">
                        <?php echo str_repeat($small_star_filled, $i); ?>
                        <?php echo str_repeat($small_star_empty, 5 - $i); ?>
                    </span>
                    <div class="lx_reviews_summary_bar_track">
                        <div class="lx_reviews_summary_bar_fill" style="width: <?php echo esc_attr($percentage); ?>%;"></div>
                    </div>
                    <span class="lx_reviews_summary_bar_count">(<?php echo number_format_i18n($count); ?>)</span>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Right: Gallery Placeholder & Button -->
            <div class="lx_reviews_actions">
                <?php if ( $can_review ) : ?>
                    <button type="button" class="lx_btn_write_review"><?php esc_html_e('Viết đánh giá', 'lx-landing'); ?> <svg class="lx_btn_icon" viewBox="0 0 24 24" width="16" height="16"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg></button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filter -->
        <div class="lx_reviews_filter">
            <span class="lx_reviews_filter_label"><?php esc_html_e('Lọc:', 'lx-landing'); ?></span>
            <button class="lx_reviews_filter_btn lx_reviews_filter_btn_active" data-rating="0">Tất cả</button>
            <button class="lx_reviews_filter_btn" data-rating="5">5 <?php echo $small_star_filled; ?></button>
            <button class="lx_reviews_filter_btn" data-rating="4">4 <?php echo $small_star_filled; ?></button>
            <button class="lx_reviews_filter_btn" data-rating="3">3 <?php echo $small_star_filled; ?></button>
            <button class="lx_reviews_filter_btn" data-rating="2">2 <?php echo $small_star_filled; ?></button>
            <button class="lx_reviews_filter_btn" data-rating="1">1 <?php echo $small_star_filled; ?></button>
        </div>
    </div>

	<div id="comments">
		<?php if ( have_comments() ) : ?>
			<ol class="lx_reviews_list">
				<?php 
                global $wp_query;
                $all_comments = $wp_query->comments;
                
                // Tách riêng comment cha (đánh giá) và các phản hồi con
                $top_level = array();
                $children = array();
                foreach ( $all_comments as $c ) {
                    if ( intval( $c->comment_parent ) === 0 ) {
                        if ( $c->comment_type === 'review' || empty( $c->comment_type ) || $c->comment_type === 'comment' ) {
                            $top_level[] = $c;
                        }
                    } else {
                        $children[] = $c;
                    }
                }
                
                // Đảo ngược đánh giá cha (mới nhất lên đầu)
                $top_level = array_reverse( $top_level );
                
                // Gộp lại để wp_list_comments dựng sơ đồ cây comment
                $reviews = array_merge( $top_level, $children );
                
                wp_list_comments( apply_filters( 'woocommerce_product_review_list_args', array( 
                    'callback' => 'lx_woo_custom_review_html' 
                ) ), $reviews ); 
                ?>
			</ol>

			<nav class="woocommerce-pagination" id="lx-reviews-pagination" style="margin-top: 30px; display: none;"></nav>
		<?php else : ?>
			<p class="woocommerce-noreviews"><?php esc_html_e( 'Chưa có đánh giá nào cho sản phẩm này.', 'lx-landing' ); ?></p>
		<?php endif; ?>
	</div>

	<?php if ( $can_review ) : ?>
		<div id="review_form_wrapper" style="display:none;">
			<div id="review_form">
				<?php
				$commenter    = wp_get_current_commenter();
				$comment_form = array(
					'title_reply'         => have_comments() ? esc_html__( 'Thêm đánh giá', 'lx-landing' ) : esc_html__( 'Hãy là người đầu tiên đánh giá &ldquo;', 'lx-landing' ) . esc_html( get_the_title() ) . esc_html__( '&rdquo;', 'lx-landing' ),
					'title_reply_to'      => esc_html__( 'Trả lời cho', 'lx-landing' ) . ' %s',
					'title_reply_before'  => '<span id="reply-title" class="comment-reply-title" role="heading" aria-level="3">',
					'title_reply_after'   => '</span>',
					'comment_notes_after' => '',
					'label_submit'        => esc_html__( 'Gửi đánh giá', 'lx-landing' ),
					'logged_in_as'        => '',
					'comment_field'       => '',
				);

				$name_email_required = (bool) get_option( 'require_name_email', 1 );
				$fields              = array(
					'author' => array(
						'label'        => __( 'Tên', 'lx-landing' ),
						'type'         => 'text',
						'value'        => $commenter['comment_author'],
						'required'     => $name_email_required,
						'autocomplete' => 'name',
					),
					'email'  => array(
						'label'        => __( 'Email', 'lx-landing' ),
						'type'         => 'email',
						'value'        => $commenter['comment_author_email'],
						'required'     => $name_email_required,
						'autocomplete' => 'email',
					),
				);

				$comment_form['fields'] = array();

				foreach ( $fields as $key => $field ) {
					$field_html  = '<p class="comment-form-' . esc_attr( $key ) . '">';
					$field_html .= '<label for="' . esc_attr( $key ) . '">' . esc_html( $field['label'] );

					if ( $field['required'] ) {
						$field_html .= '&nbsp;<span class="required">*</span>';
					}

					$field_html .= '</label><input id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="' . esc_attr( $field['type'] ) . '" autocomplete="' . esc_attr( $field['autocomplete'] ) . '" value="' . esc_attr( $field['value'] ) . '" size="30" ' . ( $field['required'] ? 'required' : '' ) . ' /></p>';

					$comment_form['fields'][ $key ] = $field_html;
				}

				$account_page_url = wc_get_page_permalink( 'myaccount' );
				if ( $account_page_url ) {
					$comment_form['must_log_in'] = '<p class="must-log-in">' . esc_html__( 'Bạn phải', 'lx-landing' ) . ' <a href="' . esc_url( $account_page_url ) . '">' . esc_html__( 'đăng nhập', 'lx-landing' ) . '</a> ' . esc_html__( 'để gửi đánh giá.', 'lx-landing' ) . '</p>';
				}

				if ( wc_review_ratings_enabled() ) {
					$comment_form['comment_field'] = '<div class="comment-form-rating"><label for="rating" id="comment-form-rating-label">' . esc_html__( 'Đánh giá của bạn', 'lx-landing' ) . ( wc_review_ratings_required() ? '&nbsp;<span class="required">*</span>' : '' ) . '</label><select name="rating" id="rating" required>
						<option value="5" selected>' . esc_html__( 'Tuyệt vời', 'lx-landing' ) . '</option>
						<option value="4">' . esc_html__( 'Tốt', 'lx-landing' ) . '</option>
						<option value="3">' . esc_html__( 'Trung bình', 'lx-landing' ) . '</option>
						<option value="2">' . esc_html__( 'Không tệ', 'lx-landing' ) . '</option>
						<option value="1">' . esc_html__( 'Rất tệ', 'lx-landing' ) . '</option>
					</select></div>';
				}

				$comment_form['comment_field'] .= '<p class="comment-form-comment"><label for="comment">' . esc_html__( 'Nhận xét của bạn', 'lx-landing' ) . '&nbsp;<span class="required">*</span></label><textarea id="comment" name="comment" cols="45" rows="8" required placeholder="Nhập đánh giá của bạn ..."></textarea></p>';

				comment_form( apply_filters( 'woocommerce_product_review_comment_form_args', $comment_form ) );
				?>
			</div>
		</div>
	<?php endif; ?>

	<div class="clear"></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Toggle review form
    var writeReviewBtn = document.querySelector('.lx_btn_write_review');
    var reviewFormWrapper = document.getElementById('review_form_wrapper');
    
    if (writeReviewBtn && reviewFormWrapper) {
        writeReviewBtn.addEventListener('click', function(e) {
            e.preventDefault();
            if (reviewFormWrapper.style.display === 'none') {
                reviewFormWrapper.style.display = 'block';
                // Cuộn xuống form
                reviewFormWrapper.scrollIntoView({ behavior: 'smooth' });
            } else {
                reviewFormWrapper.style.display = 'none';
            }
        });
    }

    // Auto select 5 stars on load with polling to avoid race conditions
    jQuery(function($) {
        var attempts = 0;
        function selectDefaultStars() {
            var $star5 = $('#respond p.stars a.star-5');
            if ($star5.length > 0) {
                $star5.trigger('click');
            } else if (attempts < 100) {
                attempts++;
                setTimeout(selectDefaultStars, 50);
            }
        }
        selectDefaultStars();
    });

    // Pagination & Filter Config
    var reviews = Array.from(document.querySelectorAll('.lx_reviews_list > li'));
    var paginationContainer = document.getElementById('lx-reviews-pagination');
    var filterBtns = document.querySelectorAll('.lx_reviews_filter_btn');
    
    var reviewsPerPage = 5;
    var currentPage = 1;
    var currentRatingFilter = '0'; // '0' means show all

    function updateReviews() {
        if (!reviews.length) return;

        // 1. Filter reviews based on rating
        var filteredReviews = reviews.filter(function(review) {
            if (currentRatingFilter === '0') {
                return true;
            } else {
                return review.getAttribute('data-rating') === currentRatingFilter;
            }
        });

        // 2. Calculate pagination
        var totalReviews = filteredReviews.length;
        var totalPages = Math.ceil(totalReviews / reviewsPerPage);

        // Adjust current page if out of bounds
        if (currentPage > totalPages) {
            currentPage = totalPages;
        }
        if (currentPage < 1) {
            currentPage = 1;
        }

        // 3. Show/hide reviews
        reviews.forEach(function(review) {
            review.style.display = 'none'; // Hide all by default
        });

        var startIndex = (currentPage - 1) * reviewsPerPage;
        var endIndex = startIndex + reviewsPerPage;
        var pageReviews = filteredReviews.slice(startIndex, endIndex);

        pageReviews.forEach(function(review) {
            review.style.display = ''; // Show reviews on current page
        });

        // 4. Render pagination links
        renderPagination(totalPages);
    }

    function renderPagination(totalPages) {
        if (!paginationContainer) return;

        if (totalPages <= 1) {
            paginationContainer.innerHTML = '';
            paginationContainer.style.display = 'none';
            return;
        }

        paginationContainer.style.display = '';
        var html = '<ul class="page-numbers">';

        // Page number buttons
        for (var i = 1; i <= totalPages; i++) {
            if (i === currentPage) {
                html += '<li><span class="page-numbers current">' + i + '</span></li>';
            } else {
                html += '<li><a class="page-numbers" href="#" data-page="' + i + '">' + i + '</a></li>';
            }
        }

        html += '</ul>';
        paginationContainer.innerHTML = html;

        // Bind events to pagination links
        var pageLinks = paginationContainer.querySelectorAll('a.page-numbers');
        pageLinks.forEach(function(link) {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                var targetPage = parseInt(this.getAttribute('data-page'));
                currentPage = targetPage;
                updateReviews();
                
                // Smooth scroll to comments top
                var commentsEl = document.getElementById('comments');
                if (commentsEl) {
                    commentsEl.scrollIntoView({ behavior: 'smooth' });
                }
            });
        });
    }

    // Bind events to filter buttons
    if (filterBtns.length > 0) {
        filterBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                filterBtns.forEach(function(b) { b.classList.remove('lx_reviews_filter_btn_active'); });
                this.classList.add('lx_reviews_filter_btn_active');

                currentRatingFilter = this.getAttribute('data-rating');
                currentPage = 1; // Reset to page 1 on filter change
                updateReviews();
            });
        });
    }

    // Initial run
    updateReviews();
});
</script>
