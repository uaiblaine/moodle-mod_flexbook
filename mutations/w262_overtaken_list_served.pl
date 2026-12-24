# W262_overtaken_list_served: a list of pages read before a write is served after it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~ && $entry['mark'] === $mark~;
    $to = q~~;
}
s/\Q$from\E/$to/;
