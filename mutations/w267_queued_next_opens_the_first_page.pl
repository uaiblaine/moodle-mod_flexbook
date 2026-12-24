# W267_queued_next_opens_the_first_page: a second press of Next while the end screen opens starts the book again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~(!onendscreen && index < state.sequence.length - 1)~;
    $to = q~(index < state.sequence.length - 1)~;
}
s/\Q$from\E/$to/;
