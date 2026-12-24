# W233_empty_map_cleared_to_list: a clear leaves the emptied map a list.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~json_encode((object) $details)~;
    $to = q~json_encode($details)~;
}
s/\Q$from\E/$to/;
