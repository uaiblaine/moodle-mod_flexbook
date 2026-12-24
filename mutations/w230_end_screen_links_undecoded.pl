# W230_end_screen_links_undecoded: the links of the end screen keep the token of the backup.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~['intro', 'endscreentext'], 'flexbook')~;
    $to = q~['intro'], 'flexbook')~;
}
s/\Q$from\E/$to/;
