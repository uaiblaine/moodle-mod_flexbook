# FB02_public_open: The public area is served without a session or a signature.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($signed !== true) {
            require_login($course, true, $cm);
~;
    $to = q~        if ($kind !== 'public') {
            require_login($course, true, $cm);
~;
}
s/\Q$from\E/$to/;
