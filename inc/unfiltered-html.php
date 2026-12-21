<?php

/**
 * Allow all HTML tags for editors and other roles.
 *
 * This allows tags like iframe, script, and style to be saved in post content
 * even for users who do not have the 'unfiltered_html' capability.
 *
 * @package lx-landing
 */

function lx_allow_unfiltered_html_tags($allowedposttags)
{
    // tag's allowable attribute
    $allowed_atts = array(
        'type' => array(),
        'align' => array(),
        'class' => array(),
        'id' => array(),
        'dir' => array(),
        'lang' => array(),
        'style' => array(),
        'xml:lang' => array(),
        'src' => array(),
        'alt' => array(),
        'href' => array(),
        'rel' => array(),
        'rev' => array(),
        'target' => array(),
        'novalidate' => array(),
        'value' => array(),
        'name' => array(),
        'tabindex' => array(),
        'action' => array(),
        'method' => array(),
        'for' => array(),
        'width' => array(),
        'height' => array(),
        'data' => array(),
        'title' => array(),
        'allow' => array(),
        'frameborder' => array(),
        'allowfullscreen' => array(),
        'webkitallowfullscreen' => array(),
        'mozallowfullscreen' => array(),
    );

    // list of tags saved to db
    $tags = [
        'center', 'form', 'label', 'input', 'textarea', 'iframe', 'script', 
        'style', 'strong', 'small', 'table', 'span', 'abbr', 'code', 
        'pre', 'div', 'img', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 
        'ol', 'ul', 'li', 'em', 'hr', 'br', 'tr', 'td', 'p', 'a', 'b', 'i'
    ];

    foreach ($tags as $tag) {
        if (isset($allowedposttags[$tag]) && is_array($allowedposttags[$tag])) {
            $allowedposttags[$tag] = array_merge($allowedposttags[$tag], $allowed_atts);
        } else {
            $allowedposttags[$tag] = $allowed_atts;
        }
    }

    return $allowedposttags;
}
add_filter("wp_kses_allowed_html", "lx_allow_unfiltered_html_tags", 1);
