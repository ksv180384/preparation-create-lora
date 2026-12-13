# Локальные модели обработки изображений

Детектор людей NanoDet использует веса [object_detection_nanodet_2022nov.onnx](https://huggingface.co/opencv/object_detection_nanodet/tree/5bfd47077350a726ad440dd7bd1e1e35e8ebcfb2). SHA-256 файла nanodet.onnx равен `4b82da9944b88577175ee23a459dce2e26e6e4be573def65b1055dc2d9720186`. Лицензия поставляется в NanoDet-LICENSE.

## YOLOE-26m-seg

Файл весов `yoloe-26m-seg.pt` берётся из [релиза Ultralytics](https://github.com/ultralytics/assets/releases/download/v8.4.0/yoloe-26m-seg.pt). SHA-256 — `585f5ec9028fd358035da8d860c27c56be285a795cba2076fba536a4391c2c83`. Условия использования публикует [Ultralytics](https://www.ultralytics.com/license).

В `yoloe-visual.npy` находятся три вектора визуальных эталонов. Для их подготовки использованы снимки примеров three.js r180 с RobotExpressive, Soldier и Xbot. Снимки не входят в контрольный набор. Контрольные суммы исходников, прямоугольники и расчёт векторов закреплены в [скрипте подготовки](../../../scripts/evaluation/prepare_yoloe_prompts.py). [Снимки three.js r180](https://github.com/mrdoob/three.js/tree/r180/examples/screenshots).

Для воспроизведения положите три JPEG из списка REFERENCES в один каталог и запустите в окружении YOLOE команду `python scripts/evaluation/prepare_yoloe_prompts.py КАТАЛОГ_JPEG src/worker/models/yoloe-26m-seg.pt /tmp/visual.npy`. Рабочий процесс использует поставляемые векторы локально.
