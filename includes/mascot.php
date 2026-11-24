<?php
// Random pet mascot: dog or cat. Set $mascot = 'dog' or 'cat' before including to force one.
$mascot = $mascot ?? (mt_rand(0, 1) ? 'dog' : 'cat');
$sound  = $mascot === 'dog' ? 'Woof!' : 'Meow!';
?>
<div class="mascot <?= e($mascot) ?>" aria-hidden="true">
  <span class="m-ear l"></span><span class="m-ear r"></span>
  <span class="m-head">
    <span class="m-eye l"><span class="m-pupil"></span></span>
    <span class="m-eye r"><span class="m-pupil"></span></span>
    <span class="m-nose"></span>
    <span class="m-tongue"></span>
    <span class="m-mouth"></span>
    <span class="m-whisk l"></span><span class="m-whisk r"></span>
  </span>
  <span class="m-paw l"></span><span class="m-paw r"></span>
</div>