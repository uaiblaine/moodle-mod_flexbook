# W268_queued_previous_opens_the_first_page: a press of Previous while the end screen opens starts the book again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~const index = onendscreen ? state.sequence.length : state.sequence.indexOf(String(state.currentanno?.id));~;
    $to = q~const index = state.sequence.indexOf(String(state.currentanno?.id));~;
}
s/\Q$from\E/$to/;
