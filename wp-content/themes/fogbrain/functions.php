<?php

define('BHFE_URL',get_bloginfo('url'));
define( 'THEME_DIR', get_template_directory() );
define( 'THEME_URI', get_template_directory_uri() );

global $fogbrain_user_id;
$fogbrain_user_id = get_current_user_id();

function register_bhfe_scripts() {
	//Theme version
	$version = wp_get_theme()->get('Version');
	//Deliver minified css for staging/prod
	$bhfe_dir = BHFE_URL.'/wp-content/themes/fogbrain';
	//Main Stylesheet
	wp_enqueue_style( 'fogbrain-main', $bhfe_dir.'/css/main.css', false, filemtime(__DIR__.'/css/main.css'), 'all' );
	wp_register_style( 'fogbrain-flexible-content', $bhfe_dir.'/css/flexible-content.css', false, $version, 'all' );
	if(get_post_type() == 'page' && !is_front_page() && !is_page('login') && !is_page('profile')) {
		wp_enqueue_style('fogbrain-flexible-content');
	}
	wp_enqueue_style('bootstrap-grid',$bhfe_dir.'/css/bootstrap-grid.min.css', false, '1.0', 'all');

	/*wp_register_script('input-mask', 'https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/3.3.4/jquery.inputmask.bundle.min.js', array('jquery'),'',true);
	if(is_page('login')) {
		wp_enqueue_script('input-mask');
	}*/
	wp_register_style('jquery-ui-autocomplete','https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css',false,'1.13.2','all');
	if(get_post_type() == 'brain') {
		wp_enqueue_style('jquery-ui-autocomplete');
	}
	wp_enqueue_script( 'jquery-ui-sortable' );
	wp_enqueue_script('jquery-ui-core');
	// Enqueue jQuery UI autocomplete
	wp_enqueue_script('jquery-ui-autocomplete');
	wp_enqueue_script('touchpunch', $bhfe_dir.'/js/jquery.ui.touch-punch.min.js',array(),'',true);
	wp_enqueue_script('fogbrain-main', $bhfe_dir.'/js/site.js', array('jquery','jquery-ui-sortable','touchpunch', 'jquery-ui-autocomplete'),filemtime(__DIR__.'/js/site.js'),true);
	global $fogbrain_user_id, $current_user;
	wp_localize_script( 'fogbrain-main', 'site_js', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'user_id' => $fogbrain_user_id,
		'display_name' => $current_user->display_name,
		'categories' => fogbrain_categories(),
		'profile_nonce' => wp_create_nonce('fogbrain_profile'),
		'logout_link' => wp_logout_url('/login')
	));
	
	wp_enqueue_style('fog-fonts','https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,500;0,600;0,700;0,800;1,500;1,600;1,700;1,800&display=swap');
	
	wp_dequeue_style('wp-block-library');
	//wp_deregister_script( 'wp-polyfill' );
  	//wp_deregister_script( 'regenerator-runtime' );
}
add_action( 'wp_enqueue_scripts', 'register_bhfe_scripts' );

function remove_jquery_migrate( $scripts ) {
	if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
			$script = $scripts->registered['jquery'];
			if ( $script->deps ) { 
				$script->deps = array_diff( $script->deps, array( 'jquery-migrate' ) );
		}
	}
}
add_action( 'wp_default_scripts', 'remove_jquery_migrate' );

add_action('wp_head','bhfe_early_head_customization');
function bhfe_early_head_customization() { 
	?>
	<meta http-equiv="content-type" content="text/html; charset=UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, viewport-fit=cover">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="apple-mobile-web-app-status-bar-style" content="black">
	<meta name="apple-mobile-web-app-title" content="Fog Brain">
	<meta name="theme-color" content="#008080" />
	<link rel='shortcut icon' href="<?php echo THEME_URI; ?>/img/fav.png" />
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

	<!-- Google tag (gtag.js) -->
	<script async src="https://www.googletagmanager.com/gtag/js?id=G-ES9293SV9X"></script>
	<script>
	window.dataLayer = window.dataLayer || [];
	function gtag(){dataLayer.push(arguments);}
	gtag('js', new Date());

	gtag('config', 'G-ES9293SV9X');
	</script>

	<?php 
}

add_theme_support( 'title-tag','menus', 'editor-color-palette' );

register_nav_menu( 'main-menu',		__( 'Main Menu', 'bhfe' ) );
register_nav_menu( 'footer-menu',	__( 'Footer Menu', 'bhfe' ) );

/* ---------------------------------------------------------------------------
 * Main Menu
 * --------------------------------------------------------------------------- */
function bhfe_wp_nav_menu( $location = 'main-menu', $depth = 4 ) {	
	$args = array( 
		'container' 		=> 'false',
		'menu_class'		=> 'menu', 
		'theme_location'	=> $location,
		'depth' 			=> $depth,
		'echo' 				=> false,
	);
	echo wp_nav_menu( $args ); 
}

add_action( 'login_enqueue_scripts', 'bhfe_login_branding' );
function bhfe_login_branding() { ?>
	<style type="text/css">
		.wp-core-ui .button, .wp-core-ui .button-secondary {
			color: #191102!important;
		}
		body.login div#login h1 a {
			background-image: url('<?php echo THEME_URI; ?>/logo.png');
			background-size: contain;
			width: 100%;
		}
		.login form .input, .login form input[type=checkbox], .login input[type=text] {
			font-family: 'Arial';
		}
		.submit .button {
			background: #fff!important;
			box-shadow: none!important;
			text-shadow: none!important;
			font-family: 'Arial';
			color: #191102!important;
			letter-spacing: 0px;
			border: 1px solid #191102!important;
		}
		.submit .button:hover,
		.submit .button:focus,
		.submit .button:active {
			background-color: #191102!important;
			color: #fff!important;
		}
		body.login {
			background: #fff;
		}
		.login form {
			border-color: #191102!important;
			border-radius: 3px;
		}
		input[type="color"], input[type="date"], input[type="datetime-local"], input[type="datetime"], input[type="email"], input[type="month"], input[type="number"], input[type="password"], input[type="search"], input[type="tel"], input[type="text"], input[type="time"], input[type="url"], input[type="week"], select, textarea {
			border-color: #191102!important;
			border-radius: 3px;
		}
		.message {
			border-color: #ffb300 !important;
			background: #ffb300 !important;
			box-shadow: none !important;
			border-radius: 3px;
		}
		#nav, #backtoblog {text-align: center!important;}
		a {color: #191102!important; text-decoration: none;}
		a:hover,
		a:hover,
		a:active {
			color: #191102!important;
			text-decoration: underline!important;
		}
	</style><?php 
} 

add_filter( 'login_headerurl', 'bhfe_loginlogo_url' );
function bhfe_loginlogo_url($url) {
     return get_bloginfo('url');
}

add_action('init','register_post_types');
function register_post_types() {
	$labels = array(
		"name" => __( "Brain", "" ),
		"singular_name" => __( "Brain", "flms" ),
		'all_items' => __( "Brains", "flms" ),
		'edit_item' => __( "Edit Brain", "flms" ),
		'update_item' => __( "Update Brain", "flms" ),
		'add_new' => __( "Add New Brain", "flms" ),
		'add_new_item' => __( "Add New Brain", "flms" ),
		'new_item_name' => __( "New Brain", "flms" ),
		'menu_name' => __( "Brains", "flms" ),
		'back_to_items' => __( "&laquo; All Brains", "flms" ),
		'not_found' => __( "No Brains found.", "flms" ),
		'not_found_in_trash' => __( "No Brains found in trash.", "flms" ),
	);
	$args = array(
		"label" => __( "Brain", "flms" ),
		"labels" => $labels,
		"description" => "",
		"public" => true,
		"publicly_queryable" => true,
		"show_ui" => true,
		"show_in_rest" => true,
		"rest_base" => "",
		"has_archive" => true,
		"show_in_menu" => true,
		"exclude_from_search" => false,
		"capability_type" => "page",
		"map_meta_cap" => true,
		"query_var" => true,
		'hierarchical' => true,
		'has_archive' => false,
		"rewrite" => array( "slug" => 'u', ), //"with_front" => false 
		//"taxonomies" => array( "supplier" ),
	);
	register_post_type( "brain", $args );
}

/**
 * Add rewrite rules for course structure
 * This could probably be simplified, but it works!
 */
add_action('init','add_rewrite_rules');
function add_rewrite_rules() {
	add_rewrite_rule(
		"^u/([^/]+)/share/([^/]+)/?$",
		'index.php?brain=$matches[1]&share=$matches[2]',
		'top'
	);
}

add_filter( 'query_vars', 'add_version_query_var');
function add_version_query_var($query_vars) {
	$query_vars[] = 'share';
	return $query_vars;
}

require_once __DIR__.'/inc/utilities.php';
require_once __DIR__.'/inc/editor.php';
require_once __DIR__.'/inc/reminder-push.php';
require_once __DIR__.'/inc/reminder-emails.php';

require_once __DIR__.'/inc/authentication.php';
require_once __DIR__.'/inc/profiles.php';
require_once __DIR__.'/inc/reminders.php';
require_once __DIR__.'/inc/reminder-parser.php';
require_once __DIR__.'/inc/openai.php';
require_once __DIR__.'/inc/reminder-display.php';

/**
 * ACF Save JSON Dir
 */
add_filter('acf/settings/save_json', 'bhfe_acf_save_point');
function bhfe_acf_save_point( $path ) {
    $path = THEME_DIR . '/acf-json';
    return $path;
}
/**
 * ACF Load JSON Dir
 */
add_filter('acf/settings/load_json', 'bhfe_acf_load_point');
function bhfe_acf_load_point( $paths ) {
    // remove original path (optional)
    unset($paths[0]);
    $paths[] = THEME_DIR . '/acf-json';
    return $paths;
}


/**
 * Add hook to add shortcodes to the content during save. This is a hack to make the has_shortcode($post->content) work with other plugins
 */
add_action('save_post','append_to_bhfe_post_content');
function append_to_bhfe_post_content($post_id){
    global $post; 
    if(function_exists('get_field')) {
        $field_name = 'flexible_content';
        //iterate each flexible section
        if ( have_rows( $field_name, $post_id ) ) {
            $content = '';
            //$rowct = 0;
            while(have_rows( $field_name, $post_id )) {
                the_row();	
                //++$rowct;
                $row_layout = get_row_layout();
                if($row_layout == 'heading') { // && $rowct > 1
                    $heading = get_sub_field('heading');
                    $tag = get_sub_field('tag');
                    $content .= '<'.$tag.'>'.$heading.'</'.$tag.'>';
                }
                if($row_layout == 'list') {
                    $list_ordering = get_sub_field('list_ordering');
                    if( have_rows('list_items') ):
                        $content .= '<'.$list_ordering.'>';
                            while ( have_rows('list_items') ) : the_row();
                                $content .= '<li>';
                                    $label = get_sub_field('label');
                                    $text = get_sub_field('text');
                                    if($label != '') {
                                        $content .= $label.' ';
                                    }
                                    if($text != '') {
                                        $content .= $text;
                                    }
                                $content .= '</li>';
                            endwhile;
                        $content .= '</'.$list_ordering.'>';
                    
                    endif;
                }
                if($row_layout == 'heading-wysiwyg-repeater') {
                    if(have_rows('sections')) {
                        
                        while(have_rows('sections')) {
                            the_row();
                            $heading = get_sub_field( 'heading' );
                            $tag = get_sub_field('tag');
                            $contents = get_sub_field('content'); 
                            
                            if($heading != '') {
                                $content .= '<'.$tag.'>'.$heading.'</'.$tag.'>';
                            }
                            if($contents != '') {
                                $content .= $contents;
                            }
                            
                        }
                        
                    }
                }
                if($row_layout == 'two_column_content' || $row_layout == 'three_column_content') {
                    $heading_type = get_sub_field('heading_type');
                    $content .= '<'.$heading_type.'>'.get_sub_field( 'heading' ).'</'.$heading_type.'>';
                    $content .= get_sub_field('content');
                    $content .= '<'.$heading_type.'>'.get_sub_field( 'heading_2' ).'</'.$heading_type.'>';
                    $content .= get_sub_field('content_2');
                    if($row_layout == 'three_column_content') {
                        $content .= '<'.$heading_type.'>'.get_sub_field( 'heading_3' ).'</'.$heading_type.'>';
                        $content .= get_sub_field('content_3');
                    }
                }
                if($row_layout == 'wysiwyg') {
                    $content .= get_sub_field('content');
                }
                if($row_layout == 'shortcode') {
                    $content .= get_sub_field('shortcode');
                }
            }
            if($content == '') {
                $content = '<!--'.print_r(get_post_meta($post_id),true).'-->';
            }
            $post = get_post( $post_id );
            $post->post_content = $content;
            //Add excerpt if it isn't set
            /*if(!has_excerpt($post_id)) {
                $post->post_excerpt = substr(strip_tags($content), 0, 100);
            }*/
            remove_action('save_post','append_to_bhfe_post_content');
            wp_update_post( $post );
            add_action('save_post','append_to_bhfe_post_content');
        }
    }    
}

/** Filter input content */
function bhfe_content_filters($content,$span = true) {
    if(!$span) {
        return do_shortcode(str_replace('^',' ',$content));
    } else {
        return do_shortcode('<span class="br">'.str_replace('^','</span><span class="br">',$content) .'</span>');
    }
}
add_filter('bhfe_content','bhfe_content_filters');

/**
 * Simple shortcode to add spacing to inputs / text areas
 */
add_shortcode('space','space_shortcode');
function space_shortcode($atts) {
    $atts = shortcode_atts( array(
        'height' => '1rem',
        'display' => '',
    ), $atts );
    return '<span class="fog-spacer '.$atts['display'].'" style="height:'.$atts['height'].'"></span>';
}

add_filter('the_content','bhfe_content_filter',99,1);
function bhfe_content_filter($content) {
    global $post;
    ob_start();
    if(function_exists('get_field')) {
        $field_name = 'flexible_content';
        $flexible_post_id = get_the_ID();
        //iterate each flexible section
        if ( have_rows( $field_name, $flexible_post_id ) ) {			
            $band = 0;
            while ( have_rows( $field_name, $flexible_post_id ) ) : the_row();	
                ++$band;
                $row_layout = get_row_layout();
                $block_color_scheme = get_sub_field('color_scheme');
                $button_style = get_sub_field('button_style');
                $first_button_color = get_sub_field('first_button_color');
                $text_alignment = get_sub_field('text_alignment');
                $band_id = get_sub_field('band_id');
                echo '<section id="bhfe-content-band-'.$band.'" class="bhfe-section '.$row_layout.' block-style-'.$block_color_scheme.' button-style-'.$button_style.' button-alternating-'.$first_button_color.' text-alignment-'.$text_alignment.'">';
                        
					if($band_id != '') {
						echo '<div id="'.$band_id.'" tabindex="-1"></div>';
					}
					$filename = THEME_DIR.'/templates/flexible-content/' . get_row_layout().'.php';
					if(file_exists($filename)) {
						include($filename);
					}   
                echo '</section>';
            endwhile;                
        } else {
            $post_type = get_post_type();
            echo '<section class="'.$post_type.'">';
                echo '<div class="container container__normal block-style-dark text-alignment-left">';
                    echo '<div class="container-content">';
                        echo $content;
                    echo '</div>';
                echo '</div>';
            echo '</section>';
        }
    } else {
        echo '<section class="default">';
            echo '<div class="container container__normal block-style-dark text-alignment-left">';
                echo '<div class="container-content">';
                    echo $content;
                echo '</div>';
            echo '</div>';
        echo '</section>';
    }
    return ob_get_clean();
}

/**
 * Add flexible content band paddings to css in header
 */
add_action('wp_head','bhfe_acf_header_css');
function bhfe_acf_header_css() {
	$flexible_post_types = array('post','page','product');
	$post_type = get_post_type();
	if(in_array($post_type,$flexible_post_types) && function_exists('get_field')) {
		$acf_field_name = 'flexible_content';
		$acf_post_id = get_the_ID();
		//iterate each flexible section
		if ( have_rows( $acf_field_name, $acf_post_id ) ) :			
			$band = 0;
			$desktop_css = '';
			$tablet_css = '';
			$mobile_css = '';
			$globals = '';
			while ( have_rows( $acf_field_name, $acf_post_id ) ) : the_row();	
				++$band;
				$row_layout = get_row_layout();
                
				//Padding
				if(get_sub_field('desktop_padding') != '2rem 0rem')
					$desktop_css .= '#wise-content-band-'.$band.'{padding:'.get_sub_field('desktop_padding').';}';
				if(get_sub_field('tablet_padding') != '2rem 0rem')
					$tablet_css .= '#wise-content-band-'.$band.'{padding:'.get_sub_field('tablet_padding').';}';
				if(get_sub_field('mobile_padding') != '2rem 0rem')
					$mobile_css .= '#wise-content-band-'.$band.'{padding:'.get_sub_field('mobile_padding').';}';
			
                //Margins
				if(get_sub_field('desktop_margin') != '0rem')
					$desktop_css .= '#wise-content-band-'.$band.'{margin:'.get_sub_field('desktop_margin').';}';
				if(get_sub_field('tablet_margin') != '0rem')
                	$tablet_css .= '#wise-content-band-'.$band.'{margin:'.get_sub_field('tablet_margin').';}';
				if(get_sub_field('mobile_margin') != '0rem')
                	$mobile_css .= '#wise-content-band-'.$band.'{margin:'.get_sub_field('mobile_margin').';}';
			endwhile;
			?>
			<style type="text/css">
				<?php echo $globals; ?>
				@media all and (min-width: 73rem) {<?php echo $desktop_css; ?>}
				@media all and (max-width: 73rem) and (min-width: 48rem) { <?php echo $tablet_css; ?> } 
				@media all and (max-width: 48rem) { <?php echo $mobile_css; ?> }
			</style><?php 
		endif;
	}
}

function featherIcon($icon,$classes = NULL, $size = NULL, $color = NULL, $background = NULL) {
    $extras = '';
    if($color != null) {
        $extras .= 'color: '.$color.';';
    }
    if($background != null) {
        $extras .= 'background-color: '.$background.';';
    }
    ob_start(); 
    include('includes/feather/'.$icon.'.svg');
    $icon_url = ob_get_clean();
    $icon_html = '<span class="feather-icon '.$classes.'"';
    if($size) {
        $icon_html .= ' style="width:'.$size.'px;height:'.$size.'px;padding-bottom:0;font-size:'.$size.'px;'.$extras.'"';
    }
    $icon_html .= ' role="presentation">'.$icon_url.'</span>';
    return $icon_html;
}
