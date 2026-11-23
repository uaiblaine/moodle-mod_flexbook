# PDE_guest_detail_raw: A guest's session keeps the posted detail as posted.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    $cdetails[] = json_encode($completion);~;
    $to = q~                    $cdetails[] = $completiondetails;~;
}
s/\Q$from\E/$to/;
