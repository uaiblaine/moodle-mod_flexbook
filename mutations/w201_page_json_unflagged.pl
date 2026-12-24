# W201_page_json_unflagged: the player's interactions are printed for the textarea to decode.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~json_encode($items, $jsonflags)~;
    $to = q~json_encode($items)~;
}
s/\Q$from\E/$to/;
