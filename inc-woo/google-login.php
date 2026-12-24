<?php
/**
 * Google Login Integration
 * 
 * @package Child_Theme
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handle Google Login OAuth Redirects and Authentication
 */
function lx_woo_handle_google_login() {
    // Only proceed if Google Login is enabled
    if (!lx_kit_get_field('lx_woo_enable_google_login', 'option')) {
        return;
    }

    // Check if the current URL contains /google-login
    if (isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], '/google-login') !== false) {
        $user_id       = get_current_user_id();
        $client_id     = lx_kit_get_field('lx_woo_google_client_id', 'option');
        $client_secret = lx_kit_get_field('lx_woo_google_client_secret', 'option');
        $redirect_uri  = home_url('/google-login');

        if (!$client_id || !$client_secret) {
            wp_die(__('Google Login chưa được cấu hình Client ID và Secret.', 'lx-landing'));
        }

        if (!$user_id) {
            if (isset($_GET['code'])) {
                $code = sanitize_text_field($_GET['code']);

                $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
                    'body' => array(
                        'code' => $code,
                        'client_id' => $client_id,
                        'client_secret' => $client_secret,
                        'redirect_uri' => $redirect_uri,
                        'grant_type' => 'authorization_code'
                    )
                ));

                if (is_wp_error($response)) {
                    wp_die(__('Lỗi kết nối tới Google.', 'lx-landing'));
                }

                $body = wp_remote_retrieve_body($response);
                $json = json_decode($body);

                if (isset($json->access_token)) {
                    $user_info_req = wp_remote_get('https://www.googleapis.com/oauth2/v1/userinfo?access_token=' . $json->access_token);
                    if (is_wp_error($user_info_req)) {
                        wp_die(__('Lỗi lấy thông tin người dùng từ Google.', 'lx-landing'));
                    }
                    
                    $user_info = json_decode(wp_remote_retrieve_body($user_info_req));

                    if (isset($user_info->email)) {
                        $given_name = isset($user_info->given_name) ? $user_info->given_name : '';
                        $family_name = isset($user_info->family_name) ? $user_info->family_name : '';
                        
                        $user_login = lx_woo_login_or_create_google_user($user_info->email, $given_name, $family_name);

                        if (is_wp_error($user_login)) {
                            wp_die($user_login->get_error_message());
                        }
                        
                        // Redirect back to my account or home
                        $redirect_to = isset($_GET['state']) ? esc_url_raw($_GET['state']) : wc_get_page_permalink('myaccount');
                        if (!$redirect_to || strpos($redirect_to, '/google-login') !== false) {
                            $redirect_to = wc_get_page_permalink('myaccount');
                        }
                        
                        wp_safe_redirect($redirect_to);
                        exit;
                    } else {
                        wp_die(__('Không thể lấy email từ tài khoản Google của bạn.', 'lx-landing'));
                    }
                } else {
                    wp_die(__('Xác thực Google thất bại. Vui lòng kiểm tra lại thông tin Client ID hoặc cấu hình Redirect URI.', 'lx-landing'));
                }
            } else {
                // Determine current URL to return to after login
                $state = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : wc_get_page_permalink('myaccount');
                
                $google_login_url = "https://accounts.google.com/o/oauth2/auth?response_type=code&client_id=" . $client_id . "&redirect_uri=" . urlencode($redirect_uri) . "&scope=email%20profile&access_type=offline&state=" . urlencode($state);
                wp_redirect($google_login_url);
                exit;
            }
        } else {
            // Already logged in
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
    }
}
add_action('init', 'lx_woo_handle_google_login');

add_action('wp_enqueue_scripts', function () {
    if (is_admin() || !lx_kit_get_field('lx_woo_enable_google_login', 'option')) {
        return;
    }
    if (function_exists('lx_kit_pro_enqueue_frontend_css')) {
        lx_kit_pro_enqueue_frontend_css();
    } elseif (defined('LX_KIT_PRO_PATH') && defined('LX_KIT_PRO_URL')) {
        $css_path = LX_KIT_PRO_PATH . 'assets/css/lx-kit-frontend.css';
        if (file_exists($css_path)) {
            wp_enqueue_style('lx-kit-frontend', LX_KIT_PRO_URL . 'assets/css/lx-kit-frontend.css', array(), (string) filemtime($css_path));
        }
    }
}, 25);

/**
 * Output Google Login Button on WooCommerce Forms
 */
function lx_woo_render_google_login_button() {
    if (!lx_kit_get_field('lx_woo_enable_google_login', 'option')) {
        return;
    }

    $client_id = lx_kit_get_field('lx_woo_google_client_id', 'option');
    if (!$client_id) return;
    
    $google_url = home_url('/google-login');
    $hide_sep   = function_exists('lx_kit_woo_should_hide_default_login') && lx_kit_woo_should_hide_default_login();
    
    echo '<div class="lx_google_login_wrap">';
    echo '<a href="' . esc_url($google_url) . '" class="lx_btn_google_login">';
    // Embedded SVG for Google logo so we don't rely on external images breaking
    echo '<svg class="lx_google_icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/><path fill="none" d="M0 0h48v48H0z"/></svg>';
    echo '<span>' . esc_html__('Tiếp tục với Google', 'lx-landing') . '</span>';
    echo '</a>';
    if (!$hide_sep) {
        echo '<p class="lx_google_separator"><span>' . esc_html__('Hoặc', 'lx-landing') . '</span></p>';
    }
    echo '</div>';
}

// Hook into WooCommerce login and register forms
add_action('woocommerce_login_form_start', 'lx_woo_render_google_login_button');
add_action('woocommerce_register_form_start', 'lx_woo_render_google_login_button');

/**
 * Helper function to login or create a WordPress user from Google profile
 * 
 * @param string $email
 * @param string $given_name
 * @param string $family_name
 * @return int|WP_Error User ID on success, WP_Error on failure
 */
function lx_woo_login_or_create_google_user($email, $given_name = '', $family_name = '') {
    $email = sanitize_email($email);
    if (!is_email($email)) {
        return new WP_Error('invalid_email', __('Email không hợp lệ.', 'lx-landing'));
    }

    $user = get_user_by('email', $email);
    $user_id = 0;

    if ($user) {
        $user_id = $user->ID;
    } else {
        // Create a valid username based on the email prefix
        $email_parts = explode('@', $email);
        $username = sanitize_user($email_parts[0], true);
        
        // Ensure username is unique
        $suffix = 1;
        $original_username = $username;
        while (username_exists($username)) {
            $username = $original_username . $suffix;
            $suffix++;
        }

        $user_new_id = wp_create_user($username, wp_generate_password(), $email);
        
        if (is_wp_error($user_new_id)) {
            return $user_new_id;
        }
        
        $user_id = $user_new_id;

        // Update first/last name if provided
        if (!empty($given_name)) {
            update_user_meta($user_id, 'first_name', sanitize_text_field($given_name));
        }
        if (!empty($family_name)) {
            update_user_meta($user_id, 'last_name', sanitize_text_field($family_name));
        }
    }

    update_user_meta($user_id, 'sign_in_with', 'google');
    
    // Set auth cookie
    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true); // true = remember me

    return $user_id;
}

/**
 * Render Google One Tap on Footer for non-logged in users
 */
function lx_woo_render_google_one_tap() {
    // Only run if Google Login is enabled and user is not logged in
    if (!lx_kit_get_field('lx_woo_enable_google_login', 'option') || is_user_logged_in()) {
        return;
    }

    $client_id = lx_kit_get_field('lx_woo_google_client_id', 'option');
    if (!$client_id) {
        return;
    }

    // Output original Google One Tap container
    echo '<div id="g_id_onload"
         data-client_id="' . esc_attr($client_id) . '"
         data-callback="lx_handle_google_one_tap_callback"
         data-auto_prompt="true">
    </div>';

    // Script to handle dynamic loading and authentication token post via AJAX
    ?>
    <script type="text/javascript">
        // Define callback globally immediately to prevent errors if cached HTML loads the SDK early
        window.lx_handle_google_one_tap_callback = function(response) {
            if (response.credential) {
                jQuery.ajax({
                    url: '<?php echo esc_url(admin_url('admin-ajax.php')); ?>',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'lx_google_one_tap_login',
                        credential: response.credential,
                        nonce: '<?php echo wp_create_nonce("lx_google_one_tap_nonce"); ?>'
                    },
                    success: function(res) {
                        if (res.success) {
                            window.location.reload();
                        } else {
                            console.error('Google One Tap Sign-In failed: ' + (res.data.message || 'Unknown error'));
                        }
                    },
                    error: function() {
                        console.error('Google One Tap Sign-In: AJAX request failed.');
                    }
                });
            }
        };

        (function() {
            var lx_google_one_tap_loaded = false;
            function lx_trigger_google_one_tap() {
                if (lx_google_one_tap_loaded) return;
                lx_google_one_tap_loaded = true;
                
                // Remove event listeners
                window.removeEventListener('scroll', lx_trigger_google_one_tap);
                window.removeEventListener('mousemove', lx_trigger_google_one_tap);
                window.removeEventListener('touchstart', lx_trigger_google_one_tap);
                
                // Dynamically load Google Identity Services SDK
                var script = document.createElement('script');
                script.src = 'https://accounts.google.com/gsi/client';
                script.async = true;
                script.defer = true;
                document.head.appendChild(script);
            }
            
            // Add listeners for interaction
            window.addEventListener('scroll', lx_trigger_google_one_tap, { passive: true });
            window.addEventListener('mousemove', lx_trigger_google_one_tap, { passive: true });
            window.addEventListener('touchstart', lx_trigger_google_one_tap, { passive: true });
        })();
    </script>
    <?php
}
add_action('wp_footer', 'lx_woo_render_google_one_tap');

/**
 * Handle Google One Tap AJAX Login Request
 */
function lx_woo_ajax_google_one_tap_login() {
    check_ajax_referer('lx_google_one_tap_nonce', 'nonce');

    $credential = isset($_POST['credential']) ? sanitize_text_field($_POST['credential']) : '';
    if (empty($credential)) {
        wp_send_json_error(array('message' => __('Thiếu thông tin xác thực từ Google.', 'lx-landing')));
    }

    $client_id = lx_kit_get_field('lx_woo_google_client_id', 'option');
    if (!$client_id) {
        wp_send_json_error(array('message' => __('Chưa cấu hình Google Client ID.', 'lx-landing')));
    }

    // Call Google Token Info API to verify the credential ID token
    $verify_url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential);
    $response = wp_remote_get($verify_url);

    if (is_wp_error($response)) {
        wp_send_json_error(array('message' => __('Không thể kết nối đến máy chủ Google để xác minh token.', 'lx-landing')));
    }

    $body = wp_remote_retrieve_body($response);
    $json = json_decode($body);

    if (isset($json->aud) && $json->aud === $client_id && !empty($json->email)) {
        if (isset($json->email_verified) && ($json->email_verified === 'true' || $json->email_verified === true)) {
            $given_name = isset($json->given_name) ? $json->given_name : '';
            $family_name = isset($json->family_name) ? $json->family_name : '';
            
            $login_result = lx_woo_login_or_create_google_user($json->email, $given_name, $family_name);

            if (is_wp_error($login_result)) {
                wp_send_json_error(array('message' => $login_result->get_error_message()));
            }

            wp_send_json_success(array('message' => __('Đăng nhập thành công.', 'lx-landing')));
        } else {
            wp_send_json_error(array('message' => __('Email tài khoản Google chưa được xác minh.', 'lx-landing')));
        }
    } else {
        wp_send_json_error(array('message' => __('Mã xác thực Google không hợp lệ.', 'lx-landing')));
    }
}
add_action('wp_ajax_nopriv_lx_google_one_tap_login', 'lx_woo_ajax_google_one_tap_login');
