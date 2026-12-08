"""Local face detection only. No identity recognition or network requests."""
import json
import os
import sys

try:
    import cv2
    candidates = [os.environ.get("WMI_RECEIPT_FACE_CASCADE", ""),
                  getattr(getattr(cv2, "data", None), "haarcascades", "") + "haarcascade_frontalface_default.xml",
                  "/usr/share/opencv4/haarcascades/haarcascade_frontalface_default.xml",
                  "/usr/share/opencv/haarcascades/haarcascade_frontalface_default.xml"]
    model = next((value for value in candidates if os.path.isfile(value)), None)
    if not model:
        raise RuntimeError("Face detector data unavailable")
    image = cv2.imread(sys.argv[1], cv2.IMREAD_GRAYSCALE)
    if image is None:
        raise RuntimeError("Image unreadable")
    height, width = image.shape
    classifier = cv2.CascadeClassifier(model)
    faces = classifier.detectMultiScale(cv2.equalizeHist(image), scaleFactor=1.1, minNeighbors=6, minSize=(50, 50))
    portrait = any(int(w) * int(h) / (width * height) >= 0.02 for x, y, w, h in faces)
    print(json.dumps({"available": True, "portrait": portrait}))
except Exception:
    print(json.dumps({"available": False, "portrait": False}))
