# FTD_view_raw_theme: view.php forces the theme named in the URL as posted.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~$ft = flexbook_url_theme(optional_param('forcetheme', null, PARAM_TEXT), $activitytheme) ?? $activitytheme;~;
    $to = q~$ft = optional_param('forcetheme', null, PARAM_TEXT) ?? $activitytheme;~;
}
s/\Q$from\E/$to/;
