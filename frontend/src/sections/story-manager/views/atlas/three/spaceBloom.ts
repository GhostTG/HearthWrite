import * as THREE from "three";

export type SpaceBloomOptions = {
  threshold?: number;
  knee?: number;
  bloomStrength?: number;
  exposure?: number;
};

type MipPair = {
  a: THREE.WebGLRenderTarget;
  b: THREE.WebGLRenderTarget;
  w: number;
  h: number;
};

const FULLSCREEN_VS = /* glsl */ `
  varying vec2 vUv;
  void main() {
    vUv = uv;
    gl_Position = vec4(position.xy, 0.0, 1.0);
  }
`;

// Rejects NaN (c != c) and clamps Inf so a stray pixel can NEVER poison the bloom pyramid!
const SAFE_RGB_GLSL = /* glsl */ `
  vec3 safeRgb(vec3 c) {
    return vec3(
      (c.r == c.r && c.r >= 0.0) ? min(c.r, 24.0) : 0.0,
      (c.g == c.g && c.g >= 0.0) ? min(c.g, 24.0) : 0.0,
      (c.b == c.b && c.b >= 0.0) ? min(c.b, 24.0) : 0.0
    );
  }
`;

const EXTRACT_FS = /* glsl */ `
  uniform sampler2D tDiffuse;
  uniform float uThreshold;
  uniform float uKnee;
  varying vec2 vUv;
  ${SAFE_RGB_GLSL}
  void main() {
    vec3 col = safeRgb(texture2D(tDiffuse, vUv).rgb);
    float br = max(col.r, max(col.g, col.b));
    float soft = clamp(br - uThreshold + uKnee, 0.0, 2.0 * uKnee);
    soft = (soft * soft) / (4.0 * uKnee + 1e-5);
    float contrib = max(soft, br - uThreshold) / max(br, 1e-5);
    gl_FragColor = vec4(col * max(0.0, contrib), 1.0);
  }
`;

const BLUR_FS = /* glsl */ `
  uniform sampler2D tDiffuse;
  uniform vec2 uDir;
  uniform vec2 uTexel;
  varying vec2 vUv;
  ${SAFE_RGB_GLSL}
  void main() {
    vec3 sum = safeRgb(texture2D(tDiffuse, vUv).rgb) * 0.227027;
    vec2 off1 = uDir * uTexel * 1.384615;
    vec2 off2 = uDir * uTexel * 3.230769;
    sum += (safeRgb(texture2D(tDiffuse, vUv + off1).rgb) + safeRgb(texture2D(tDiffuse, vUv - off1).rgb)) * 0.316216;
    sum += (safeRgb(texture2D(tDiffuse, vUv + off2).rgb) + safeRgb(texture2D(tDiffuse, vUv - off2).rgb)) * 0.070270;
    gl_FragColor = vec4(sum, 1.0);
  }
`;

const COMPOSITE_FS = /* glsl */ `
  uniform sampler2D tScene;
  uniform sampler2D tBloom0;
  uniform sampler2D tBloom1;
  uniform sampler2D tBloom2;
  uniform float uBloomStrength;
  uniform float uExposure;
  varying vec2 vUv;
  ${SAFE_RGB_GLSL}

  vec3 aces(vec3 x) {
    const float a = 2.51;
    const float b = 0.03;
    const float c = 2.43;
    const float d = 0.59;
    const float e = 0.14;
    return clamp((x * (a * x + b)) / (x * (c * x + d) + e), 0.0, 1.0);
  }

  void main() {
    vec3 scene = safeRgb(texture2D(tScene, vUv).rgb);
    vec3 bloom =
      safeRgb(texture2D(tBloom0, vUv).rgb) * 0.34 +
      safeRgb(texture2D(tBloom1, vUv).rgb) * 0.42 +
      safeRgb(texture2D(tBloom2, vUv).rgb) * 0.44;

    vec3 hdr = scene + bloom * uBloomStrength;
    vec2 vc = vUv * 2.0 - 1.0;
    float vig = 1.0 - dot(vc * vec2(0.85, 0.95), vc * vec2(0.85, 0.95)) * 0.20;
    hdr *= clamp(vig, 0.68, 1.0);

    vec3 mapped = aces(hdr * uExposure);
    vec3 srgb = pow(max(mapped, vec3(1e-5)), vec3(1.0 / 2.2));
    float dither = (fract(sin(dot(vUv * 1024.0, vec2(12.9898, 78.233))) * 43758.5453) - 0.5) / 255.0;
    gl_FragColor = vec4(srgb + dither, 1.0);
  }
`;

const MAX_BLOOM_WIDTH = 1440;
const MAX_BLOOM_HEIGHT = 900;

/**
 * Low-VRAM 3-mip selective HDR bloom + ACES filmic tone-mapping composer
 * for HearthWrite 3D Space presets (Solar System & Planetary Globe).
 * Enables WebGL2 MSAA (samples: 4 on desktop, 0 on mobile/WebGL1) and
 * sanitizes NaN/Inf on every pass.
 */
export class SpaceBloomComposer {
  private readonly renderer: THREE.WebGLRenderer;
  private readonly rtType: THREE.TextureDataType;
  public readonly msaaSamples: number;
  private width = 0;
  private height = 0;
  private sceneRT: THREE.WebGLRenderTarget | null = null;
  private mips: MipPair[] = [];

  private readonly quadCam: THREE.OrthographicCamera;
  private readonly quadGeo: THREE.PlaneGeometry;
  private readonly extractMat: THREE.ShaderMaterial;
  private readonly blurMat: THREE.ShaderMaterial;
  private readonly compositeMat: THREE.ShaderMaterial;
  private readonly quadMesh: THREE.Mesh;
  private readonly quadScene: THREE.Scene;

  constructor(renderer: THREE.WebGLRenderer, width: number, height: number) {
    this.renderer = renderer;
    const isWebGL2 = renderer.capabilities.isWebGL2;
    const gl = renderer.getContext();
    const hasHalfFloat =
      isWebGL2
        ? Boolean(gl.getExtension("EXT_color_buffer_float") || gl.getExtension("EXT_color_buffer_half_float"))
        : Boolean(gl.getExtension("OES_texture_half_float"));
    this.rtType = hasHalfFloat ? THREE.HalfFloatType : THREE.UnsignedByteType;
    const isMobile =
      typeof window !== "undefined" &&
      (Boolean(window.matchMedia?.("(pointer: coarse)").matches) ||
        Math.min(window.innerWidth || 1024, window.innerHeight || 768) <= 768);
    const capSamples = (renderer.capabilities as { maxSamples?: number }).maxSamples;
    const maxSamples = isWebGL2
      ? Math.min(4, typeof capSamples === "number" && Number.isFinite(capSamples) ? capSamples : 4)
      : 0;
    this.msaaSamples = isWebGL2 && !isMobile && maxSamples > 0 ? maxSamples : 0;

    this.quadCam = new THREE.OrthographicCamera(-1, 1, 1, -1, 0, 1);
    this.quadGeo = new THREE.PlaneGeometry(2, 2);

    this.extractMat = new THREE.ShaderMaterial({
      vertexShader: FULLSCREEN_VS,
      fragmentShader: EXTRACT_FS,
      uniforms: {
        tDiffuse: { value: null },
        uThreshold: { value: 0.82 },
        uKnee: { value: 0.35 },
      },
      depthTest: false,
      depthWrite: false,
    });

    this.blurMat = new THREE.ShaderMaterial({
      vertexShader: FULLSCREEN_VS,
      fragmentShader: BLUR_FS,
      uniforms: {
        tDiffuse: { value: null },
        uDir: { value: new THREE.Vector2(1, 0) },
        uTexel: { value: new THREE.Vector2(1 / 512, 1 / 512) },
      },
      depthTest: false,
      depthWrite: false,
    });

    this.compositeMat = new THREE.ShaderMaterial({
      vertexShader: FULLSCREEN_VS,
      fragmentShader: COMPOSITE_FS,
      uniforms: {
        tScene: { value: null },
        tBloom0: { value: null },
        tBloom1: { value: null },
        tBloom2: { value: null },
        uBloomStrength: { value: 0.72 },
        uExposure: { value: 1.06 },
      },
      depthTest: false,
      depthWrite: false,
    });

    this.quadMesh = new THREE.Mesh(this.quadGeo, this.extractMat);
    this.quadScene = new THREE.Scene();
    this.quadScene.add(this.quadMesh);

    this.resize(width, height);
  }

  private disposeTargets(): void {
    this.sceneRT?.dispose();
    this.sceneRT = null;
    for (const m of this.mips) {
      m.a.dispose();
      m.b.dispose();
    }
    this.mips = [];
  }

  resize(width: number, height: number): void {
    const scale = Math.min(1, MAX_BLOOM_WIDTH / Math.max(1, width), MAX_BLOOM_HEIGHT / Math.max(1, height));
    const w = Math.max(2, Math.round(width * scale));
    const h = Math.max(2, Math.round(height * scale));
    if (w === this.width && h === this.height && this.sceneRT) return;
    this.width = w;
    this.height = h;
    this.disposeTargets();

    const baseOpts: THREE.RenderTargetOptions = {
      type: this.rtType,
      minFilter: THREE.LinearFilter,
      magFilter: THREE.LinearFilter,
      format: THREE.RGBAFormat,
      depthBuffer: false,
      stencilBuffer: false,
    };

    // Use WebGL2 MSAA (4x on desktop, 0 on mobile/WebGL1) so planet limbs, thin orbit rings,
    // and jump gates render crisp without jaggies; fall back safely to 0 if unsupported.
    try {
      this.sceneRT = new THREE.WebGLRenderTarget(w, h, {
        ...baseOpts,
        depthBuffer: true,
        samples: this.msaaSamples,
      });
    } catch {
      this.sceneRT = new THREE.WebGLRenderTarget(w, h, {
        ...baseOpts,
        depthBuffer: true,
        samples: 0,
      });
    }

    let mw = Math.max(2, w >> 1);
    let mh = Math.max(2, h >> 1);
    for (let i = 0; i < 3; i++) {
      this.mips.push({
        a: new THREE.WebGLRenderTarget(mw, mh, baseOpts),
        b: new THREE.WebGLRenderTarget(mw, mh, baseOpts),
        w: mw,
        h: mh,
      });
      mw = Math.max(2, mw >> 1);
      mh = Math.max(2, mh >> 1);
    }
  }

  render(scene: THREE.Scene, camera: THREE.Camera, opts: SpaceBloomOptions = {}): void {
    if (!this.sceneRT || this.mips.length < 3) return;
    const r = this.renderer;
    const prevTone = r.toneMapping;
    const prevColorSpace = r.outputColorSpace;

    r.toneMapping = THREE.NoToneMapping;
    r.outputColorSpace = THREE.LinearSRGBColorSpace;

    this.extractMat.uniforms.uThreshold.value = opts.threshold ?? 0.82;
    this.extractMat.uniforms.uKnee.value = opts.knee ?? 0.35;
    this.compositeMat.uniforms.uBloomStrength.value = opts.bloomStrength ?? 0.72;
    this.compositeMat.uniforms.uExposure.value = opts.exposure ?? 1.06;

    r.setRenderTarget(this.sceneRT);
    r.clear();
    r.render(scene, camera);

    this.quadMesh.material = this.extractMat;
    this.extractMat.uniforms.tDiffuse.value = this.sceneRT.texture;
    r.setRenderTarget(this.mips[0].a);
    r.render(this.quadScene, this.quadCam);

    this.quadMesh.material = this.blurMat;
    for (let i = 0; i < this.mips.length; i++) {
      const m = this.mips[i];
      const srcTex = i === 0 ? m.a.texture : this.mips[i - 1].a.texture;
      this.blurMat.uniforms.tDiffuse.value = srcTex;
      (this.blurMat.uniforms.uDir.value as THREE.Vector2).set(1, 0);
      (this.blurMat.uniforms.uTexel.value as THREE.Vector2).set(1 / m.w, 1 / m.h);
      r.setRenderTarget(m.b);
      r.render(this.quadScene, this.quadCam);

      this.blurMat.uniforms.tDiffuse.value = m.b.texture;
      (this.blurMat.uniforms.uDir.value as THREE.Vector2).set(0, 1);
      r.setRenderTarget(m.a);
      r.render(this.quadScene, this.quadCam);
    }

    this.quadMesh.material = this.compositeMat;
    this.compositeMat.uniforms.tScene.value = this.sceneRT.texture;
    this.compositeMat.uniforms.tBloom0.value = this.mips[0].a.texture;
    this.compositeMat.uniforms.tBloom1.value = this.mips[1].a.texture;
    this.compositeMat.uniforms.tBloom2.value = this.mips[2].a.texture;
    r.setRenderTarget(null);
    r.render(this.quadScene, this.quadCam);

    r.toneMapping = prevTone;
    r.outputColorSpace = prevColorSpace;
  }

  dispose(): void {
    this.disposeTargets();
    this.quadGeo.dispose();
    this.extractMat.dispose();
    this.blurMat.dispose();
    this.compositeMat.dispose();
  }
}
