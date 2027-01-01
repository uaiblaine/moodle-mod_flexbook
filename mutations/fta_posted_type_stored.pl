# FTA_posted_type_stored: The browser names the type a form writes.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            'type' => $this->authoritative_type(),
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
