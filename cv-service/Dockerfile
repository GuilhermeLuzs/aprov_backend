FROM python:3.12-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends libgl1 libgles2 libegl1 libglib2.0-0 \
    && rm -rf /var/lib/apt/lists/*

ENV MPLCONFIGDIR=/tmp/matplotlib

WORKDIR /srv

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

ADD https://storage.googleapis.com/mediapipe-models/object_detector/efficientdet_lite0/int8/1/efficientdet_lite0.tflite models/efficientdet_lite0.tflite

COPY app app

RUN useradd --system --no-create-home cv && chown -R cv /srv
USER cv

EXPOSE 8000

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1"]
