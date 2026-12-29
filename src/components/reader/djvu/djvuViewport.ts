// The part of pdf.js's PageViewport that its TextLayer and AnnotationLayer use.
// pdfjs-dist 5.4.296 does not export PageViewport at run time.

type Matrix = [number, number, number, number];
type Point = [number, number];

interface ViewportOptions {
    viewBox: readonly [number, number, number, number];
    userUnit?: number;
    scale: number;
    rotation: number;
    offsetX?: number;
    offsetY?: number;
    dontFlip?: boolean;
}

const ROTATIONS: Record<number, Matrix> = {
    0: [1, 0, 0, -1],
    90: [0, 1, 1, 0],
    180: [-1, 0, 0, 1],
    270: [0, -1, -1, 0],
};

const rotationMatrix = (rotation: number, dontFlip: boolean): Matrix => {
    const normalised = ((rotation % 360) + 360) % 360;
    const matrix = ROTATIONS[normalised];
    if (!matrix) throw new Error('Invalid viewport rotation.');
    return dontFlip ? [matrix[0], matrix[1], -matrix[2], -matrix[3]] : matrix;
};

const applyTransform = (x: number, y: number, matrix: readonly number[]): Point => [
    x * matrix[0]! + y * matrix[2]! + matrix[4]!,
    x * matrix[1]! + y * matrix[3]! + matrix[5]!,
];

const applyInverseTransform = (x: number, y: number, matrix: readonly number[]): Point => {
    const determinant = matrix[0]! * matrix[3]! - matrix[1]! * matrix[2]!;
    return [
        (x * matrix[3]! - y * matrix[2]! + matrix[2]! * matrix[5]! - matrix[4]! * matrix[3]!) /
            determinant,
        (-x * matrix[1]! + y * matrix[0]! + matrix[1]! * matrix[4]! - matrix[0]! * matrix[5]!) /
            determinant,
    ];
};

export class DjvuPageViewport {
    readonly viewBox: [number, number, number, number];
    readonly userUnit: number;
    readonly scale: number;
    readonly rotation: number;
    readonly offsetX: number;
    readonly offsetY: number;
    readonly transform: [number, number, number, number, number, number];
    readonly width: number;
    readonly height: number;

    constructor({
        viewBox,
        userUnit = 1,
        scale,
        rotation,
        offsetX = 0,
        offsetY = 0,
        dontFlip = false,
    }: ViewportOptions) {
        this.viewBox = [...viewBox];
        this.userUnit = userUnit;
        this.scale = scale;
        this.rotation = rotation;
        this.offsetX = offsetX;
        this.offsetY = offsetY;
        const scaled = scale * userUnit;
        const [rotateA, rotateB, rotateC, rotateD] = rotationMatrix(rotation, dontFlip);
        const centerX = (viewBox[2] + viewBox[0]) / 2;
        const centerY = (viewBox[3] + viewBox[1]) / 2;
        const quarterTurn = rotateA === 0;
        this.width = (quarterTurn ? viewBox[3] - viewBox[1] : viewBox[2] - viewBox[0]) * scaled;
        this.height = (quarterTurn ? viewBox[2] - viewBox[0] : viewBox[3] - viewBox[1]) * scaled;
        const offsetCanvasX =
            (quarterTurn ? Math.abs(centerY - viewBox[1]) : Math.abs(centerX - viewBox[0])) *
                scaled +
            offsetX;
        const offsetCanvasY =
            (quarterTurn ? Math.abs(centerX - viewBox[0]) : Math.abs(centerY - viewBox[1])) *
                scaled +
            offsetY;
        this.transform = [
            rotateA * scaled,
            rotateB * scaled,
            rotateC * scaled,
            rotateD * scaled,
            offsetCanvasX - rotateA * scaled * centerX - rotateC * scaled * centerY,
            offsetCanvasY - rotateB * scaled * centerX - rotateD * scaled * centerY,
        ];
    }

    get rawDims(): { pageWidth: number; pageHeight: number; pageX: number; pageY: number } {
        const [x, y, right, top] = this.viewBox;
        return { pageWidth: right - x, pageHeight: top - y, pageX: x, pageY: y };
    }

    clone({
        scale = this.scale,
        rotation = this.rotation,
        offsetX = this.offsetX,
        offsetY = this.offsetY,
        dontFlip = false,
    }: {
        scale?: number;
        rotation?: number;
        offsetX?: number;
        offsetY?: number;
        dontFlip?: boolean;
    } = {}): DjvuPageViewport {
        return new DjvuPageViewport({
            viewBox: [...this.viewBox],
            userUnit: this.userUnit,
            scale,
            rotation,
            offsetX,
            offsetY,
            dontFlip,
        });
    }

    convertToViewportPoint(x: number, y: number): Point {
        return applyTransform(x, y, this.transform);
    }

    convertToViewportRectangle(rect: readonly number[]): number[] {
        const topLeft = applyTransform(rect[0]!, rect[1]!, this.transform);
        const bottomRight = applyTransform(rect[2]!, rect[3]!, this.transform);
        return [topLeft[0], topLeft[1], bottomRight[0], bottomRight[1]];
    }

    convertToPdfPoint(x: number, y: number): Point {
        return applyInverseTransform(x, y, this.transform);
    }
}
