<?php
chdir('/home/claude/sgt'); require 'includes/ml.php';
$M = mlMatrix(); $subs = getSubjects();
echo json_encode(['matrix'=>$M], JSON_UNESCAPED_SLASHES), "\n";
$reg = mlRegressions();
$out = ['reg'=>$reg];
$cl = mlClusters();
$out['clusters'] = array_map(fn($g)=>['label'=>$g['label'],'mean'=>$g['mean'],'ids'=>array_column($g['members'],'id')], $cl['groups']);
$out['pred7'] = mlPredictMissing(7);
$out['anoms'] = mlAnomalies();
$out['plan1'] = mlPlan(mlStudentRows(1));
file_put_contents('/tmp/ml_php.json', json_encode($out));
echo "ok\n";
