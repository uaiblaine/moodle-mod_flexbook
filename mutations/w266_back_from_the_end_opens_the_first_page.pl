# W266_back_from_the_end_opens_the_first_page: back from the end screen to a page that is gone opens the first page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~const before = onendscreen ? state.sequence.length : here;~;
    $to = q~const before = here;~;
}
s/\Q$from\E/$to/;
