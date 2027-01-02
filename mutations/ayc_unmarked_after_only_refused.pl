# AYC_unmarked_after_only_refused: The clear the player offers is refused after its own un-mark took the activity back.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (empty($advanced['deleteaftercomplete']) || $stillcompleted) {~;
    $to = q~        if (true) {~;
}
s/\Q$from\E/$to/;
