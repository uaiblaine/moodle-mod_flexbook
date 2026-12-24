# L20_refresh_forgets_the_page: a refreshed page that goes after completion opens the next one.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            // Still the current page, or one removed after completion would lead to the next instead.
~;
    $to = q~            state.currentanno = null;
~;
}
s/\Q$from\E/$to/;
