# W269_start_heading_turns_the_page: the heading over the pages before the first chapter leads to the next page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~} else if (id === 'firstpage' || id === 0) {~;
    $to = q~} else if (id === 'firstpage') {~;
}
s/\Q$from\E/$to/;
