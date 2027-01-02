# FB03_iv_signature_accepted: A link mod_interactivevideo signed opens a flexbook file.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~verify_request($context, 'mod_flexbook', $args)~;
    $to = q~verify_request($context, 'mod_interactivevideo', $args)~;
}
s/\Q$from\E/$to/;
