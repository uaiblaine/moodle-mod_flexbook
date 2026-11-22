# FTF_url_theme_not_boost: flexbook_url_theme() refuses boost without the site setting, which format_mtube sends.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme && $requested !== 'boost') {~;
    $to = q~if (empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme) {~;
}
s/\Q$from\E/$to/;
