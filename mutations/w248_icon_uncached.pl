# W248_icon_uncached: the icon is asked for without a revision.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            'rev' => theme_get_revision(),
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
