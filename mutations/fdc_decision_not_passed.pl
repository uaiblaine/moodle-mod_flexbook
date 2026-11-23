# FDC_decision_not_passed: pluginfile sends with the request's own forcedownload only.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    $forcedownload = $forcedownload || flexbook_pluginfile_forcedownload($filearea);~;
    $to = q~    $forcedownload = (bool) $forcedownload;~;
}
s/\Q$from\E/$to/;
