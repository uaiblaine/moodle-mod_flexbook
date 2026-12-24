# W251_globals_swapped: a page can be moved above the ones pinned to the top.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$rows.not('.deleted, .global-interaction')~;
    $to = q~$rows.not('.deleted')~;
}
s/\Q$from\E/$to/;
