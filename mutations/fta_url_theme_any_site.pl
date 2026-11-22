# FTA_url_theme_any_site: flexbook_url_theme() honours any installed theme whatever the site setting says.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme && $requested !== 'boost') {~;
    $to = q~if (false && empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme && $requested !== 'boost') {~;
}
s/\Q$from\E/$to/;
