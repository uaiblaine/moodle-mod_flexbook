# AX_details_not_json: The interaction details are stored whether or not they are a JSON map.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            || !is_array(json_decode($details, true))
~;
    $to = q~            || false
~;
}
s/\Q$from\E/$to/;
