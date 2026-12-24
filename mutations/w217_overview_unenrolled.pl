# W217_overview_unenrolled: the overview counts people no longer enrolled.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            [$enrolledsql, $params] = get_enrolled_sql($this->cm->context);~;
    $to = q~            [$enrolledsql, $params] = ['SELECT id FROM {user}', []];~;
}
s/\Q$from\E/$to/;
