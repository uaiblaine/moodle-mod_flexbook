# W261_stored_percentage_over_100: a stored percentage above 100 is asked for as it is.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return min(100, (int) $stored);~;
    $to = q~return (int) $stored;~;
}
s/\Q$from\E/$to/;
