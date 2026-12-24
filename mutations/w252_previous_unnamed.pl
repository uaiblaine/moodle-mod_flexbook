# W252_previous_unnamed: the previous button has no name.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                aria-label="{{#str}}previousanno, mod_flexbook{{/str}}"
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
