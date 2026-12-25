package main
import("image";"image/color";"math";"testing")
func TestCircleKeepsColorAndTransparency(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,20,30));for y:=0;y<30;y++{for x:=0;x<20;x++{src.SetNRGBA(x,y,color.NRGBA{190,80,40,255})}}
 out:=resizeMask(src,166,166,83,"portrait");if out.NRGBAAt(0,0).A!=0||out.NRGBAAt(83,83)!=(color.NRGBA{190,80,40,255}){t.Fatal("wrong mask or color")};area:=0.0;soft:=0
 for y:=0;y<166;y++{for x:=0;x<166;x++{a:=out.NRGBAAt(x,y).A;area+=float64(a)/255;if a>0&&a<255{soft++};if a!=out.NRGBAAt(165-x,y).A||a!=out.NRGBAAt(x,165-y).A{t.Fatal("asymmetric mask")}}}
 if soft<400||math.Abs(area-math.Pi*83*83)>3{t.Fatal("mask must have smooth subpixel coverage")}
}
func TestRoundCoverAndSourceAlpha(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,10,10));for y:=0;y<10;y++{for x:=0;x<10;x++{src.SetNRGBA(x,y,color.NRGBA{240,100,50,128})}}
 out:=resizeMask(src,195,292,16,"stretch");if out.NRGBAAt(0,0).A!=0||out.NRGBAAt(97,100)!=(color.NRGBA{240,100,50,128}){t.Fatal("source alpha/color lost")};if out.NRGBAAt(97,0).A!=128{t.Fatal("flat edge was clipped")}
}

func TestCoverUsesActualSourceAspect(t *testing.T){
 src:=image.NewNRGBA(image.Rect(0,0,100,200));for y:=0;y<200;y++{for x:=0;x<100;x++{src.SetNRGBA(x,y,color.NRGBA{uint8(x),uint8(y),0,255})}}
 out:=resizeMask(src,100,100,0,"cover");a:=out.NRGBAAt(25,25);b:=out.NRGBAAt(75,75);if a.R!=25||a.G!=75||b.R!=75||b.G!=125{t.Fatalf("cover distorted source: %v %v",a,b)}
 square:=image.NewNRGBA(image.Rect(0,0,100,100));for y:=0;y<100;y++{for x:=0;x<100;x++{square.SetNRGBA(x,y,color.NRGBA{uint8(x),uint8(y),0,255})}}
 out=resizeMask(square,100,100,50,"portrait");a=out.NRGBAAt(50,50);if a.R!=50||a.G!=50{t.Fatalf("square portrait stretched: %v",a)}
}
