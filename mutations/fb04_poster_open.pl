# FB04_poster_open: The poster is served without a session.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($signed !== true) {
            require_login($course, true, $cm);
~;
    $to = q~        if ($signed !== true && $filearea !== 'posterimage') {
            require_login($course, true, $cm);
~;
}
s/\Q$from\E/$to/;
