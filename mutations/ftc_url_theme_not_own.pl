# FTC_url_theme_not_own: flexbook_url_theme() refuses the activity's own theme without the site setting.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~if (empty($CFG->allowthemechangeonurl) && $requested !== $activitytheme && $requested !== 'boost') {~;
    $to = q~if (empty($CFG->allowthemechangeonurl) && $requested !== 'boost') {~;
}
s/\Q$from\E/$to/;
