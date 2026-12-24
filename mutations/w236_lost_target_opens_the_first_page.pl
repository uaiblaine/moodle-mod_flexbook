# W236_lost_target_opens_the_first_page: a target that is gone opens the first page.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~resolvedId = state.sequence[neighbour] || 'endscreen';~;
    $to = q~resolvedId = visibleAnnos.length > 0 ? visibleAnnos[0].id : 'endscreen';~;
}
s/\Q$from\E/$to/;
