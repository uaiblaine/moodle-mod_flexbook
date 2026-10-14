# BH_privacy_numeric_folder: The export folder of an answer is its bare log id again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $folder = ['log', 'answer_' . $data->id];~;
    $to = q~            $folder = ['log', $data->id];~;
}
s/\Q$from\E/$to/;
