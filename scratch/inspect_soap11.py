import cv2
import numpy as np

im11 = cv2.imread('image/Soap/11.png')
h, w = im11.shape[:2]

# Let's inspect rows around the soap bar top (around y=15% to 25%)
print("--- Soap Bar Top ---")
for y in range(40, 100, 5):
    row = im11[y, :]
    print(f"y={y} ({y/h:.3f}): min={np.min(row, axis=0)}, max={np.max(row, axis=0)}")

# Let's inspect the box corners and edges
print("--- Soap Box Bottom ---")
for y in range(300, 360, 5):
    row = im11[y, :]
    print(f"y={y} ({y/h:.3f}): min={np.min(row, axis=0)}, max={np.max(row, axis=0)}")
