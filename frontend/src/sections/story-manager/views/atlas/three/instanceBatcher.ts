import * as THREE from "three";

type InstanceBucket = {
  geometry: THREE.BufferGeometry;
  material: THREE.Material;
  castShadow: boolean;
  receiveShadow: boolean;
  matrices: number[];
  colors: number[] | null;
};

const UP_AXIS = new THREE.Vector3(0, 1, 0);
const SCRATCH_POS = new THREE.Vector3();
const SCRATCH_QUAT = new THREE.Quaternion();
const SCRATCH_SCALE = new THREE.Vector3();
const SCRATCH_MAT4 = new THREE.Matrix4();
const SCRATCH_COLOR = new THREE.Color();

/**
 * Collects transforms (and optional per-instance colors) grouped by
 * (geometry, material, castShadow, receiveShadow) and emits batched
 * THREE.InstancedMesh instances with proper disposal tracking.
 */
export class InstanceBatcher {
  private buckets = new Map<
    THREE.BufferGeometry,
    Map<THREE.Material, Map<number, InstanceBucket>>
  >();

  private getBucket(
    geometry: THREE.BufferGeometry,
    material: THREE.Material,
    castShadow: boolean,
    receiveShadow: boolean,
  ): InstanceBucket {
    let byMat = this.buckets.get(geometry);
    if (!byMat) {
      byMat = new Map();
      this.buckets.set(geometry, byMat);
    }
    let byFlags = byMat.get(material);
    if (!byFlags) {
      byFlags = new Map();
      byMat.set(material, byFlags);
    }
    const flags = (castShadow ? 2 : 0) | (receiveShadow ? 1 : 0);
    let bucket = byFlags.get(flags);
    if (!bucket) {
      bucket = {
        geometry,
        material,
        castShadow,
        receiveShadow,
        matrices: [],
        colors: null,
      };
      byFlags.set(flags, bucket);
    }
    return bucket;
  }

  add(
    geometry: THREE.BufferGeometry,
    material: THREE.Material,
    x: number,
    y: number,
    z: number,
    sx: number,
    sy: number,
    sz: number,
    ry = 0,
    castShadow = true,
    receiveShadow = true,
    color?: THREE.Color | number,
  ): void {
    SCRATCH_POS.set(x, y, z);
    if (ry !== 0) {
      SCRATCH_QUAT.setFromAxisAngle(UP_AXIS, ry);
    } else {
      SCRATCH_QUAT.identity();
    }
    SCRATCH_SCALE.set(sx, sy, sz);
    SCRATCH_MAT4.compose(SCRATCH_POS, SCRATCH_QUAT, SCRATCH_SCALE);
    this.addMatrix(geometry, material, SCRATCH_MAT4, castShadow, receiveShadow, color);
  }

  addMatrix(
    geometry: THREE.BufferGeometry,
    material: THREE.Material,
    matrix: THREE.Matrix4,
    castShadow = true,
    receiveShadow = true,
    color?: THREE.Color | number,
  ): void {
    const bucket = this.getBucket(geometry, material, castShadow, receiveShadow);
    const prevCount = bucket.matrices.length / 16;
    const e = matrix.elements;
    for (let i = 0; i < 16; i++) {
      bucket.matrices.push(e[i]);
    }

    if (color !== undefined) {
      if (!bucket.colors) {
        bucket.colors = new Array<number>(prevCount * 3).fill(1);
      }
      if (typeof color === "number") {
        SCRATCH_COLOR.setHex(color);
      } else {
        SCRATCH_COLOR.copy(color);
      }
      bucket.colors.push(SCRATCH_COLOR.r, SCRATCH_COLOR.g, SCRATCH_COLOR.b);
    } else if (bucket.colors) {
      bucket.colors.push(1, 1, 1);
    }
  }

  build(
    target: THREE.Group,
    disposables: Array<{ dispose: () => void }>,
  ): THREE.InstancedMesh[] {
    const meshes: THREE.InstancedMesh[] = [];

    for (const byMat of this.buckets.values()) {
      for (const byFlags of byMat.values()) {
        for (const bucket of byFlags.values()) {
          const count = bucket.matrices.length / 16;
          if (count === 0) continue;

          const mesh = new THREE.InstancedMesh(bucket.geometry, bucket.material, count);
          (mesh.instanceMatrix.array as Float32Array).set(bucket.matrices);
          mesh.instanceMatrix.needsUpdate = true;

          if (bucket.colors) {
            for (let i = 0; i < count; i++) {
              SCRATCH_COLOR.setRGB(
                bucket.colors[i * 3],
                bucket.colors[i * 3 + 1],
                bucket.colors[i * 3 + 2],
              );
              mesh.setColorAt(i, SCRATCH_COLOR);
            }
            if (mesh.instanceColor) mesh.instanceColor.needsUpdate = true;
          }

          mesh.castShadow = bucket.castShadow;
          mesh.receiveShadow = bucket.receiveShadow;
          mesh.computeBoundingSphere();

          target.add(mesh);
          disposables.push(mesh);
          meshes.push(mesh);
        }
      }
    }

    this.buckets.clear();
    return meshes;
  }
}
