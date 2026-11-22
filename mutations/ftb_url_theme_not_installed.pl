# FTB_url_theme_not_installed: flexbook_url_theme() honours a theme that is not installed.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (!array_key_exists($requested, core_component::get_plugin_list('theme'))) {~;
    $to = q~if (false && !array_key_exists($requested, core_component::get_plugin_list('theme'))) {~;
}
s/\Q$from\E/$to/;
