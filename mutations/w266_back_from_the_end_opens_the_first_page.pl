# W266_back_from_the_end_opens_the_first_page: back or a second press of a jump to a page that is gone, from the end screen, opens the first page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~const here = onendscreen ? state.sequence.length : state.sequence.indexOf(~;
    $to = q~const here = state.sequence.indexOf(~;
}
s/\Q$from\E/$to/;
