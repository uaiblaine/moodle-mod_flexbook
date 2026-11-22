# FTE_embed_raw_theme: embed.php forces the theme named in the URL as posted.
# Literal text on both sides: \Q quotes the pattern.
BEGIN {
    $from = q~$forcetheme = flexbook_url_theme($forcetheme, $activitytheme);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
