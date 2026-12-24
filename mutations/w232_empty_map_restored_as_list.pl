# W232_empty_map_restored_as_list: an empty map of views is restored as a list.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~json_encode((object) $newdetails)~;
    $to = q~json_encode($newdetails)~;
}
s/\Q$from\E/$to/;
