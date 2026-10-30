<?php

namespace App\Http\Controllers;

use DataTables;
use App\Models\YecEmailRecipients;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class YecEmailRecipientsController extends Controller
{
    // 0-Admin, 1-QAS DCC, 4-QAS Validator (QAS only)
    const ALLOWED_POSITIONS = [0, 1, 4];

    public function __construct(){
        $this->middleware(function ($request, $next) {
            abort_unless(self::canAccess(session('global_user')), 403);
            return $next($request);
        });
    }

    public static function canAccess($globalUser){
        return $globalUser && in_array((int) $globalUser->position, self::ALLOWED_POSITIONS, true);
    }

    public function index(){
        return view('yec_email_recipients');
    }

    public function viewYecEmailRecipientsInfo(Request $request){
        $recipient_details = YecEmailRecipients::get();

        return DataTables::of($recipient_details)
        ->addColumn('action', function($recipient_details){
            $result = "";
            $result .= "<center>";
            $result .= "<button class='btn btn-secondary btn-sm btnEdit mr-1' data-id='$recipient_details->id'><i class='fa-solid fa-pen-to-square'></i></button>";
            if($recipient_details->status == 0){
                $result .= "<button class='btn btn-danger btn-sm btnDisable' data-id='$recipient_details->id'><i class='fa-solid fa-ban'></i></button>";
            }
            else{
                $result .= "<button class='btn btn-success btn-sm btnEnable' data-id='$recipient_details->id'><i class='fa-solid fa-rotate-left'></i></button>";
            }
            $result .= "</center>";
            return $result;
        })
        ->addColumn('status_label', function($recipient_details){
            $result = "";
            $result .= "<center>";

            if($recipient_details->status == 0){
                $result .= "<span class='badge rounded-pill bg-success'>Active</span>";
            }else{
                $result .= "<span class='badge rounded-pill bg-danger'>Inactive</span>";
            }
            $result .= "</center>";

            return $result;
        })
        ->rawColumns(['action', 'status_label'])
        ->make(true);
    }

    public function addYecEmailRecipientsInfo(Request $request){
        $validation = array(
            'name'    => ['required', 'string', 'max:255'],
            'email'   => ['required', 'email', 'max:255', Rule::unique('yec_email_recipients', 'email')->ignore($request->id)],
            'section' => ['required', 'string', 'max:255']
        );

        $data = $request->all();
        $validator = Validator::make($data, $validation);
        if ($validator->fails()) {
            return response()->json(['result' => '0', 'error' => $validator->messages()]);
        }else{
            DB::beginTransaction();

            try{
                $process_array = array(
                    'name'    => $request->name,
                    'email'   => $request->email,
                    'section' => $request->section
                );

                if(isset($request->id)){ // EDIT
                    YecEmailRecipients::where('id', $request->id)
                    ->update($process_array);
                }else{ // ADD
                    YecEmailRecipients::create($process_array);
                }

                DB::commit();
                return response()->json(['result' => 1, 'msg' => 'Transaction Succesful']);
            }catch(\Throwable $e){
                DB::rollback();

                \Log::error('YEC email recipient save failed', [
                    'error' => $e->getMessage(),
                    'line' => $e->getLine(),
                    'file' => $e->getFile(),
                ]);

                return response()->json([
                    'result' => '0',
                    'message' => 'Failed to save YEC email recipient.',
                ], 500);
            }
        }
    }

    public function getYecEmailRecipientsById(Request $request){
        return YecEmailRecipients::where('id', $request->id)->first();
    }

    public function updateYecEmailRecipientsStatus(Request $request){
        DB::beginTransaction();

        try {
            $recipient = YecEmailRecipients::findOrFail($request->id);

            $recipient->status = $recipient->status == 1 ? 0 : 1;
            $recipient->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'new_status' => $recipient->status,
                'message' => 'YEC email recipient status updated successfully.'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('YEC email recipient status update failed', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update YEC email recipient status.',
            ], 500);
        }
    }
}
